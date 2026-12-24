# Migrer une installation serveur vers Docker

Cette procédure fait passer une installation « classique » (nginx, php-fpm et MySQL/MariaDB installés sur le serveur, déploiement par `dploy.sh`) vers la [stack Docker de production](install.serveur.docker.md).

Elle se déroule en trois temps : **préparation** sans toucher à la production, **répétition** sur une copie des données, puis **bascule** pendant une courte fenêtre de maintenance (de 15 à 30 minutes selon la taille de la base). La recette de la nouvelle installation se fait **avant** de lui ouvrir le trafic : tant qu'elle n'est pas ouverte, le retour arrière ne perd aucune donnée. L'ancienne installation n'est ni modifiée ni supprimée : le retour arrière reste possible.

Dans les commandes, on suppose :

* `backups/` désigne le dossier des sauvegardes de la stack, à côté de `compose.yaml` (`/opt/gestion-compte/backups`). Si `BACKUP_DIR` est défini dans le `.env` de la stack (avec un chemin sans espace : les commandes de ce guide ne le protègent pas), c'est ce dossier qu'il faut lire, **sur le serveur de la stack**, partout où ce guide écrit `backups/` **ou** `/opt/gestion-compte/backups/…` : un fichier (`migration.sql`, `retour-arriere.sql.gz`) doit y être écrit ou copié, faute de quoi le conteneur ne le voit pas sous `/backups`. Dans une migration vers un nouveau serveur, l'ancien serveur n'a ni stack ni `.env` : il n'y a pas de `BACKUP_DIR` et `/opt/gestion-compte/backups` y est simplement un dossier de travail ;
* l'ancienne installation dans `/var/www/gestion-compte` et sa base nommée `gestion_compte` (à adapter) ;
* la nouvelle stack dans `/opt/gestion-compte` ;
* la **même version** de l'application des deux côtés. Mettre à jour l'ancienne installation avant de migrer, ou migrer vers la même version puis mettre à jour : ne pas faire les deux à la fois.

Deux cas, signalés au fil du texte :

* **même serveur** : la stack remplace nginx, php-fpm et MySQL sur la machine actuelle. Si ce serveur héberge **aussi d'autres sites** (« serveur partagé »), rien de cela ne peut être remplacé : la stack reste derrière le nginx existant, en [proxy](install.serveur.docker.md#derrière-un-proxy-existant). Ce cas change les étapes 1.3 (`TRUSTED_PROXIES`, `TRUSTED_HOSTS`), 3.1, 3.6, 5.1, 5.4 et la section 6, signalées au fil du texte ;
* **nouveau serveur** : la stack tourne sur une autre machine, et le DNS bascule vers elle.

## 1. Préparation (sans interruption)

1. **Inventaire** de l'ancienne installation, à garder sous la main :
   * le fichier `.env` (`/var/www/gestion-compte/.env`) ;
   * les tâches planifiées : la crontab de root (`sudo crontab -l`), celle de `www-data` (`sudo crontab -l -u www-data`), `/etc/crontab`, `/etc/cron.d/`, `/etc/cron.{hourly,daily,weekly,monthly}/` et les minuteries systemd (`systemctl list-timers`). Noter où se trouve chacune, y compris celles qui passent par un script plutôt que d'appeler `bin/console` directement ; les comparer avec [`.docker/prod/crontab`](../.docker/prod/crontab), qui reprend les tâches du [guide d'installation](install.serveur.md#crontab). Pour une tâche qui passe par un script ou une minuterie, voir ce qu'elle lance : `cat <script>`, ou `systemctl cat <nom>.timer <nom>.service`. Une tâche locale en plus est à signaler, elle n'existera plus après la bascule. À l'inverse, une tâche de la crontab de référence **absente** de l'ancien serveur (`app:shift:reminder`, par exemple) sera lancée par la nouvelle stack : des e-mails ou des rappels partiraient alors pour la première fois après la bascule. Décider avant la bascule si c'est voulu (une tâche oubliée sur l'ancien serveur, ou une tâche que la coopérative avait délibérément retirée) ; sinon, ne pas démarrer `cron` (étape 3.7) avant d'avoir tranché, et ne lancer aucun `docker compose up -d --wait` sans nom de service d'ici là, qui le démarrerait aussi : la crontab de la stack fait partie de l'image, elle ne se modifie pas sur le serveur. Si la coopérative avait retiré cette tâche exprès, laisser `cron` arrêté coupe aussi les autres (génération des créneaux, alertes…) : le signaler dans une issue du projet **avant** la bascule, et ne pas rester sans `cron`. Ne retenir que les tâches qui appellent `bin/console`, touchent le dossier de l'installation ou la base (sauvegardes comprises) : les autres (`e2scrub_all`, `phpsessionclean`, mises à jour `apt`, `exim`…) appartiennent au système et ne sont pas concernées ;
   * la configuration nginx du site, en particulier toute règle ajoutée localement ;
   * la version de la base : `mysql --version` ;
   * le fuseau horaire de PHP et celui de la base. Pour PHP, côté web et côté tâches planifiées (adapter la version ; `no value` : aucun fuseau défini, PHP était alors en UTC), plus un éventuel réglage propre au pool PHP-FPM, que `-i` ne montre pas :

     ```shell
     sudo php-fpm7.4 -i | grep date.timezone
     php7.4 -i | grep date.timezone
     grep -r date.timezone /etc/php/7.4/fpm/pool.d/
     sudo mysql -N -e "SELECT @@system_time_zone, @@global.time_zone"
     ```

     La stack règle sur `TZ` (`Europe/Paris` par défaut, réglable dans `.env`) le fuseau de PHP **et** celui de MariaDB. Les dates sont enregistrées en base sans fuseau : si l'ancien fuseau était autre, les dates déjà enregistrées (dates de création, d'historique) seront lues avec un décalage égal à l'écart entre les deux fuseaux (1 ou 2 h selon la saison, depuis UTC). Deux choix, à faire avant la bascule :
     * garder l'ancien fuseau, en mettant `TZ` à cette valeur dans `.env` (`TZ=UTC` si aucun n'était défini) : rien ne change, à condition que PHP (web et tâches) et la base aient eu le même fuseau ; sinon, le signaler dans une issue du projet avant de migrer ;
     * passer à l'heure locale (`Europe/Paris`) : l'application calcule désormais « maintenant » à l'heure du magasin, mais les dates enregistrées avant la migration apparaissent décalées ;
   * la taille des données : `du -sh /var/www/gestion-compte/public/uploads` pour les fichiers et, pour la base (en Mo) :

     ```shell
     sudo mysql -N -e "SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024) FROM information_schema.tables WHERE table_schema = 'gestion_compte'"
     ```
2. **Nouveau serveur uniquement** : baisser le TTL des enregistrements DNS du domaine, `A` et `AAAA` s'il existe (300 secondes, par exemple), au moins une journée avant la bascule.
3. **Installer la stack** en suivant le [guide d'installation](install.serveur.docker.md), étapes 1 à 3, **sans démarrer** (pas de `docker compose up`). Pour `app.env`, partir de l'ancien `.env` (et non de `app.env.dist`, qui ne sert pas ici) : à l'étape 3 du guide, remplacer les commandes `cp`, `chown` et `chmod` par celle qui convient ici, puis ouvrir le fichier. Dans les deux cas, `app.env` n'est à aucun moment lisible par d'autres que root et le groupe `33` :

   ```shell
   cd /opt/gestion-compte
   # même serveur
   sudo install -m 640 -o root -g 33 /var/www/gestion-compte/.env app.env
   # nouveau serveur, depuis le nouveau serveur (`ancien` étant l'ancien serveur)
   bash -o pipefail -c "ssh ancien 'sudo cat /var/www/gestion-compte/.env' | sudo sh -c 'umask 077; cat > app.env'" \
       && sudo test -s app.env && sudo chown root:33 app.env && sudo chmod 640 app.env && echo "COPIE OK"
   # dans les deux cas
   sudo nano app.env
   ```

   Sur un nouveau serveur, ne continuer que si `COPIE OK` s'affiche : sinon, `app.env` est vide ou incomplet.

   Si `sudo` demande un mot de passe sur l'ancien serveur, la commande `ssh` échoue : elle n'a pas de terminal pour le saisir. Copier alors d'abord le fichier dans le dossier personnel, lisible par ce compte seulement (`ssh -t ancien 'sudo install -m 600 -o "$USER" /var/www/gestion-compte/.env ~/app.env'`), remplacer `sudo cat /var/www/gestion-compte/.env` par `cat ~/app.env` dans la commande ci-dessus, puis supprimer `~/app.env` sur l'ancien serveur, une fois `COPIE OK` affiché : `ssh ancien 'rm ~/app.env'`.

   Dans `app.env`, changer seulement :

   | Variable | Nouvelle valeur |
   |---|---|
   | `DATABASE_URL` | `mysql://gestion_compte:<MARIADB_PASSWORD>@database:3306/gestion_compte?serverVersion=mariadb-10.11.19&charset=utf8mb4` |
   | `MAILER_DSN` | un `smtp://…` (ni `sendmail://`, ni `localhost`, qui désigne désormais le conteneur) |
   | `TRUSTED_PROXIES` | vide (ligne vide, commentée ou absente : c'est équivalent), sauf [derrière un proxy existant](install.serveur.docker.md#derrière-un-proxy-existant), donc sur un serveur partagé |
   | `TRUSTED_HOSTS` | le domaine du site (`'^membres\.macoop\.fr$'`) : **obligatoire** [derrière un proxy existant](install.serveur.docker.md#derrière-un-proxy-existant), sans inconvénient dans les autres cas |

   Garder `APP_SECRET` et `SWIPE_CARD_SECRET` à l'identique : le premier sert aux connexions mémorisées, le second aux QR codes des badges et à certains liens envoyés par e-mail. `APP_ENV` peut rester tel quel : l'image impose `prod`.

   **Pour la répétition**, mettre provisoirement `MAILER_DSN=null://null` : la nouvelle stack travaille sur une copie des vraies données, elle ne doit envoyer aucun e-mail aux membres. Remettre le vrai `MAILER_DSN` juste avant la bascule.
4. **Pour la répétition** : sur le même serveur, les ports 80 et 443 sont occupés par nginx jusqu'à la bascule ; sur un nouveau serveur, le DNS ne pointe pas encore vers lui, Caddy ne peut donc pas obtenir de certificat. Dans les deux cas, démarrer la stack en HTTP local avec ces trois réglages provisoires dans `.env` : **remplacer** la valeur de `SITE_ADDRESS` (le domaine) par `:80`, et ajouter les deux autres lignes. Si ces lignes existent déjà en commentaire dans `.env` (copie de `.env.dist`), elles valent `80` et `443` : les décommenter sans changer leur valeur ne suffit pas, il faut mettre celles ci-dessous. Une seconde ligne `SITE_ADDRESS` ne remplacerait pas la première : il n'en faut qu'une.

   ```ini
   SITE_ADDRESS=:80
   HTTP_PUBLISH=127.0.0.1:8080
   HTTPS_PUBLISH=127.0.0.1:8443
   ```

   À l'ouverture du trafic (étape 3.6), on fera l'inverse : remettre le domaine dans `SITE_ADDRESS` et retirer les lignes `HTTP_PUBLISH` et `HTTPS_PUBLISH`.

## 2. Répétition (sans interruption)

Le but est de valider l'import, les migrations et la configuration sur une copie, sans couper la production.

1. **Exporter** la base de production dans un fichier, sur l'ancien serveur. `--single-transaction` réalise une copie cohérente sans bloquer l'application.

   **Depuis MySQL 8** (et non MariaDB ou MySQL 5.7, pour lesquels rien n'est à faire), deux ajouts, tous deux nécessaires : `--set-gtid-purged=OFF` dans la commande `mysqldump` ci-dessous (sinon l'import échoue sur `Unknown system variable 'GTID_PURGED'`), et, une fois l'export vérifié, sur l'ancien serveur et **avant toute copie**, le remplacement de la collation par défaut de MySQL 8, inconnue de MariaDB (sinon `Unknown collation 'utf8mb4_0900_ai_ci'`) : `sudo sed -i 's/utf8mb4_0900_ai_ci/utf8mb4_unicode_ci/g' /opt/gestion-compte/backups/migration.sql`.

   ```shell
   sudo mkdir -p -m 700 /opt/gestion-compte/backups
   sudo sh -c 'umask 077; mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 gestion_compte > /opt/gestion-compte/backups/migration.sql'
   sudo tail -n 1 /opt/gestion-compte/backups/migration.sql   # doit afficher "-- Dump completed on …"
   ```

   **Ne jamais importer un export qui ne se termine pas par `-- Dump completed`** : un export incomplet ou vide s'importerait sans erreur, et les migrations recréeraient ensuite une base vide qui a l'air saine. Dans tous les cas, c'est la répétition qui valide l'import.

   **Nouveau serveur** : rapatrier ensuite le fichier, depuis le nouveau serveur. `scp` ne peut pas le lire (il n'est lisible que par root, dans un dossier réservé à root) : il est lu en root par `ssh`, et écrit lisible par root seulement. Puis vérifier la copie de la même façon :

   ```shell
   cd /opt/gestion-compte
   bash -o pipefail -c "ssh ancien 'sudo cat /opt/gestion-compte/backups/migration.sql' | sudo sh -c 'umask 077; cat > backups/migration.sql'" \
       && sudo tail -n 1 backups/migration.sql   # doit afficher "-- Dump completed on …"
   ```

   Le tube est lancé par `bash -o pipefail`, comme pour `app.env` : sans cela, si `sudo` échoue sur l'ancien serveur, la commande se termine quand même avec le code 0, et laisse un fichier vide. Ne continuer que si la ligne `-- Dump completed` s'affiche.

   Si `sudo` demande un mot de passe sur l'ancien serveur, procéder comme pour `app.env` à l'étape 1.3 : copie préalable dans le dossier personnel, lisible par ce compte seulement, puis suppression (le fichier contient toute la base : si la séquence est interrompue, supprimer `~/migration.sql` avant de la reprendre).

   ```shell
   ssh -t ancien 'sudo install -m 600 -o "$USER" /opt/gestion-compte/backups/migration.sql ~/migration.sql'
   bash -o pipefail -c "ssh ancien 'cat ~/migration.sql' | sudo sh -c 'umask 077; cat > backups/migration.sql'" \
       && sudo tail -n 1 backups/migration.sql   # doit afficher "-- Dump completed on …"
   ssh ancien 'rm ~/migration.sql'
   ```
2. **Importer** dans la nouvelle base, depuis le conteneur (le dossier `backups/` y est monté) :

   ```shell
   cd /opt/gestion-compte
   sudo docker compose up -d --wait database
   sudo docker compose exec -T database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" < /backups/migration.sql'
   ```

   Si l'import échoue sur une vue avec `DEFINER` (compte inexistant dans la nouvelle base) : `` sudo sed -i -E 's/DEFINER=`[^`]+`@`[^`]+`/DEFINER=CURRENT_USER/g' backups/migration.sql ``, puis relancer l'import.

   Vérifier que les données sont là, en comparant avec l'ancienne base (`sudo mysql gestion_compte -e '…'`) :

   ```shell
   sudo docker compose exec -T database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" -e "SELECT COUNT(*) FROM membership; SELECT COUNT(*) FROM shift; SELECT MAX(id) FROM shift;"'
   ```
3. Copier les fichiers envoyés (logos de services, images d'événements). Le tube est lancé par `bash -o pipefail` : si la création de l'archive échoue (fichier illisible, connexion coupée), la commande échoue au lieu de laisser une copie partielle qui a l'air réussie.

   * **même serveur** :

     ```shell
     sudo bash -o pipefail -c 'tar -C /var/www/gestion-compte/public/uploads -c . \
         | docker compose run --rm --no-deps -T php tar -C public/uploads -x' \
         && echo "COPIE TERMINÉE"
     ```

   * **nouveau serveur** : l'archive est créée sur l'ancien serveur et extraite sur le nouveau (depuis le nouveau serveur, `ancien` étant l'ancien serveur, avec un compte qui peut lire les fichiers) :

     ```shell
     bash -o pipefail -c "ssh ancien 'tar -C /var/www/gestion-compte/public/uploads -c .' \
         | sudo docker compose run --rm --no-deps -T php tar -C public/uploads -x" \
         && echo "COPIE TERMINÉE"
     ```

   L'extraction se fait dans le conteneur, en `www-data` : les droits sont corrects d'office. Ne continuer que si `COPIE TERMINÉE` s'affiche, puis **comparer** la liste des fichiers (taille et chemin) des deux côtés : la commande liste les différences, et affiche `COPIE IDENTIQUE` s'il n'y en a pas. Pendant la répétition, l'ancienne installation reste en service : un écart sur des fichiers récents est normal. À la bascule, les écritures sont coupées et il ne doit plus y en avoir.

   ```shell
   # même serveur
   diff <(sudo find /var/www/gestion-compte/public/uploads -type f -printf '%s %P\n' | sort) \
        <(sudo docker compose run --rm --no-deps -T php find public/uploads -type f -printf '%s %P\n' | sort) \
       && echo "COPIE IDENTIQUE"
   # nouveau serveur : la liste de l'ancien serveur vient de ssh
   diff <(ssh ancien "find /var/www/gestion-compte/public/uploads -type f -printf '%s %P\n'" | sort) \
        <(sudo docker compose run --rm --no-deps -T php find public/uploads -type f -printf '%s %P\n' | sort) \
       && echo "COPIE IDENTIQUE"
   ```
4. Démarrer l'application, **sans le service `cron`** (les tâches planifiées tournent encore sur l'ancienne installation), et jouer les migrations :

   ```shell
   sudo docker compose up -d --wait web php
   sudo docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
   sudo docker compose exec php php bin/console doctrine:schema:validate --skip-sync
   ```

   Sur une base qui était déjà à jour, il ne doit y avoir aucune migration à jouer. `doctrine:schema:validate` ne doit signaler aucune erreur de **Mapping** : c'est elle qui compte. Sans `--skip-sync`, la commande compare aussi la base au mapping et peut afficher `[ERROR]` sur la partie Database : cet écart existe déjà dans les installations actuelles, à l'identique avant et après la migration. **Ne jamais lancer `doctrine:schema:update`** pour le « corriger » : seules les migrations modifient le schéma.
5. Tester (voir [Recette](#4-recette)) :
   * **même serveur** (stack sur le port 8080, étape 1.4) : depuis le serveur, `curl -H 'Host: <domaine>' http://127.0.0.1:8080/login`. Depuis un poste, par un tunnel SSH, **sous le nom de domaine du site** :
     1. ajouter la ligne `127.0.0.1 <domaine>` au fichier hosts du poste (`/etc/hosts`, ou `C:\Windows\System32\drivers\etc\hosts` sous Windows) ;
     2. ouvrir le tunnel : `ssh -L 8080:127.0.0.1:8080 serveur` ;
     3. ouvrir `http://<domaine>:8080` dans le navigateur.

     Ne pas utiliser `http://localhost:8080` : `TRUSTED_HOSTS` (étape 1.3) n'accepte que le domaine du site, la requête est refusée et le navigateur affiche une erreur 502 (et, même sans cela, le cookie de session est réservé au domaine, `ROUTER_REQUEST_CONTEXT_HOST`, que le navigateur refuse pour `localhost`). Les e-mails envoyés pendant la recette contiennent des liens en `http://<domaine>:8080/…`, qui ne fonctionnent que pendant la recette. **Retirer la ligne du fichier hosts** une fois la recette terminée : sinon, ce poste continue d'aller chercher le site sur lui-même.
   * **nouveau serveur** : tant que le DNS pointe vers l'ancien, Caddy ne peut pas obtenir de certificat pour le domaine. Le plus simple est de répéter aussi en HTTP local : mêmes réglages provisoires qu'à l'étape 1.4 dans le `.env` du nouveau serveur, puis les mêmes tests sur son port 8080. Ces réglages provisoires restent en place pendant toute la bascule, jusqu'à l'ouverture du trafic (étape 3.6) : la recette de la bascule se fait elle aussi par le port 8080.
6. **Répéter l'import du [retour arrière après l'ouverture](#après-louverture-du-trafic)**, qui réimporte la base de la stack dans l'ancien serveur. C'est l'import dans l'autre sens : un export de MariaDB 10.11 que l'ancien client `mysql` doit accepter, à vérifier maintenant plutôt qu'en pleine maintenance. L'import se fait dans une base d'essai, l'ancienne base n'est pas touchée ; il s'agit toutefois d'une copie complète, sur le serveur de production : prévoir l'espace disque, et un moment creux si la base est volumineuse.

   Sur le serveur de la stack, exporter (l'application peut tourner, c'est un essai) puis vérifier l'export, comme à l'étape 5.1 :

   ```shell
   cd /opt/gestion-compte
   sudo docker compose exec -T database bash -o pipefail -c 'umask 077; mariadb-dump --single-transaction --routines --triggers -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" | gzip > /backups/retour-arriere.sql.gz || { rm -f /backups/retour-arriere.sql.gz; exit 1; }'
   # doit afficher "-- Dump completed on …" (sinon le fichier est supprimé)
   sudo docker compose exec -T database bash -o pipefail -c 'gzip -t /backups/retour-arriere.sql.gz && gunzip -c /backups/retour-arriere.sql.gz | tail -n 1 | grep "Dump completed" || { rm -f /backups/retour-arriere.sql.gz; exit 1; }'
   ```

   **Nouveau serveur** : copier le fichier sur l'ancien serveur, depuis le nouveau. Comme à l'étape 2.1, `scp` ne convient pas : le fichier n'est lisible que par root, et il doit le rester de l'autre côté. Le tube est lancé par `bash -o pipefail`, comme la copie des fichiers envoyés : une lecture qui échoue d'un côté fait échouer la commande. Ne continuer que si `COPIE TERMINÉE` s'affiche :

   ```shell
   cd /opt/gestion-compte
   bash -o pipefail -c "sudo cat backups/retour-arriere.sql.gz \
       | ssh ancien 'sudo sh -c \"umask 077; mkdir -p /opt/gestion-compte/backups && cat > /opt/gestion-compte/backups/retour-arriere.sql.gz\"'" \
       && echo "COPIE TERMINÉE"
   ```

   Si `sudo` demande un mot de passe sur l'ancien serveur, cette commande échoue (pas de terminal pour le saisir) : passer par le dossier personnel, le fichier restant lisible par ce compte seulement, puis l'y déplacer en root, en ne lançant la seconde commande qu'après `COPIE TERMINÉE` :

   ```shell
   bash -o pipefail -c "sudo cat backups/retour-arriere.sql.gz | ssh ancien 'umask 077; cat > ~/retour-arriere.sql.gz'" \
       && echo "COPIE TERMINÉE"
   ssh -t ancien 'sudo mkdir -p -m 700 /opt/gestion-compte/backups && sudo mv ~/retour-arriere.sql.gz /opt/gestion-compte/backups/ && sudo chown root:root /opt/gestion-compte/backups/retour-arriere.sql.gz'
   ```

   Le `chown` est nécessaire : après `mv`, le fichier appartient encore au compte de connexion, alors qu'il doit être lisible par root seulement, comme dans la commande sans mot de passe.

   Puis, sur l'ancien serveur, lancer les commandes **une par une** :

   ```shell
   f=/opt/gestion-compte/backups/retour-arriere.sql.gz

   # 1. Créer la base d'essai. Si elle existe déjà, la commande échoue : s'arrêter là,
   #    elle n'a pas été créée par cette procédure et ne doit pas être supprimée.
   sudo mysql -e 'CREATE DATABASE gestion_compte_essai' && echo "BASE D'ESSAI CRÉÉE"

   # 2. Importer
   sudo gzip -t "$f" && sudo bash -o pipefail -c "gunzip -c '$f' | mysql gestion_compte_essai" && echo "IMPORT OK"

   # 3. Une fois les essais d'import terminés (voir ci-dessous), supprimer la base d'essai
   sudo mysql -e 'DROP DATABASE gestion_compte_essai'
   ```

   Ne continuer que si `IMPORT OK` s'affiche, en notant la commande d'import qui a fonctionné : c'est elle que l'étape 5.3 reprendra. Erreur connue : `ERROR at line 1: Unknown command '\-'`, avec un client MariaDB trop ancien (constaté avec 10.5.24), qui ne connaît pas la première ligne des exports récents (`/*M!999999\- enable the sandbox mode */`). Il suffit de la retirer à l'import : refaire l'étape 2 avec cette commande, avant l'étape 3 (l'import ayant échoué dès la première ligne, la base d'essai est encore vide) :

   ```shell
   sudo gzip -t "$f" && sudo bash -o pipefail -c "gunzip -c '$f' | sed '1{/sandbox mode/d}' | mysql gestion_compte_essai" && echo "IMPORT OK"
   ```

   Le client de MySQL 8 accepte cette première ligne : avec lui, l'import passe sans la retirer.

   Toute autre erreur (syntaxe propre à MariaDB refusée par MySQL, par exemple) est à résoudre avant la bascule ; supprimer la base d'essai (étape 3) avant de recommencer à l'étape 1.

   `IMPORT OK` suffit : inutile d'interroger la base d'essai. Une requête sur une de ses vues échoue avec `ERROR 1143` ou `ERROR 1356` : le `DEFINER` de la vue est un compte qui n'a de droits que sur `gestion_compte`, pas sur `gestion_compte_essai`. C'est une fausse alerte, propre à la base d'essai : le vrai retour arrière importe dans `gestion_compte`.

   Supprimer ensuite `retour-arriere.sql.gz` des deux côtés : il contient les données des membres.
7. Remettre à zéro avant la vraie bascule : `sudo docker compose down --volumes` et `sudo rm backups/migration.sql`. **Attention** : `--volumes` supprime la base et les fichiers de la stack, ce qui est voulu ici. Une fois la stack en production, ne plus l'utiliser, sauf pour [retenter la bascule](#retenter-la-bascule) après un retour arrière, dans les conditions qui y sont décrites.

## 3. Bascule (fenêtre de maintenance)

Prévenir les membres. Pendant la fenêtre, l'ancienne installation ne doit plus rien écrire : sinon, ces écritures seraient perdues.

La nouvelle stack ne reçoit **aucun trafic public avant la recette** : elle reste en HTTP local, avec les réglages provisoires de l'étape 1.4, jusqu'à l'étape 6. Tant qu'elle n'est pas ouverte, seule la recette y écrit, et le [retour arrière](#5-retour-arrière) ne perd rien.

1. **Couper les écritures** sur l'ancienne installation :
   * **serveur partagé** (stack derrière nginx, étape 3.6) : garder d'abord une copie du fichier du site, hors de `sites-enabled` (`sudo cp /etc/nginx/sites-available/<site> ~/nginx-<site>.avant-migration`, à adapter à l'installation). L'étape 3.6 en remplace le `server`, et le retour arrière (étapes 5.1 et 5.4) en a besoin ;
   * mettre nginx en maintenance (page statique ou `return 503;` dans le `server` du site, puis `sudo systemctl reload nginx`) ;
   * suspendre les tâches planifiées, **chacune de celles relevées à l'étape 1.1, là où elle se trouve** : commenter leurs lignes (`sudo crontab -e`, `sudo crontab -e -u www-data`, `/etc/crontab`, fichiers de `/etc/cron.d/`), déplacer les scripts des dossiers `/etc/cron.*/` hors de ces dossiers (en notant où, pour le retour arrière), désactiver les minuteries systemd (`sudo systemctl disable --now <nom>.timer`, qui tient aussi après un redémarrage). Une tâche oubliée continuerait d'écrire dans l'ancienne base et d'envoyer des e-mails, en double avec la nouvelle installation. Les crontabs, elles, se vérifient d'une commande, qui ne doit rien afficher sur sa sortie standard (adapter le chemin à l'installation ; un message `no crontab for …` sur la sortie d'erreur est normal) :

     ```shell
     { sudo crontab -l; sudo crontab -l -u www-data; sudo cat /etc/crontab /etc/cron.d/*; } | grep -v '^[[:space:]]*#' | grep -E 'bin/console|/var/www/gestion-compte|mysqldump'
     ```

     Elle ne trouve que ces motifs (dont une sauvegarde `mysqldump` placée dans une crontab) : une tâche relevée à l'étape 1.1 sous une autre forme (script, minuterie) se vérifie à la main, d'après l'inventaire.

   * **attendre que plus rien n'écrive**. Au rechargement, nginx laisse ses anciens processus terminer les requêtes déjà engagées ; une tâche `bin/console` peut aussi être en cours. PHP-FPM reste **en service** : il peut servir d'autres sites. Répéter ces deux commandes jusqu'à ce qu'elles n'affichent plus rien :

     ```shell
     ps -C nginx -o pid,args | grep 'shutting down'
     sudo mysql -N -e "SELECT id, user, command, time FROM information_schema.processlist WHERE db = 'gestion_compte' AND id <> CONNECTION_ID()"
     ```

     La première liste les processus nginx qui terminent leurs requêtes, la seconde les connexions encore ouvertes sur la base (requêtes web, `bin/console`, sauvegarde en cours…).

     Une tâche planifiée **déjà lancée** continue malgré sa suspension (déplacer un script ou désactiver une minuterie n'arrête pas son exécution en cours), et elle peut n'ouvrir sa connexion à la base que plus tard : la seconde commande ne la voit pas encore. Attendre aussi que plus aucune tâche de l'inventaire ne tourne. Cette commande ne doit rien afficher (y ajouter le nom des scripts relevés à l'étape 1.1, sur le modèle de `[b]in/console`, les crochets évitant que `grep` se trouve lui-même) ; pour une minuterie, `systemctl is-active <nom>.service` doit répondre `inactive` :

     ```shell
     ps -eo pid,etime,args | grep -E '[b]in/console|[m]ysqldump'
     ```

     Une connexion qui ne se ferme jamais appartient à un autre programme : l'identifier (colonnes `user` et `command`) avant de continuer. De même, si nginx sert d'autres sites, un de ses anciens processus peut rester ouvert pour une connexion longue (websocket, keep-alive) : vérifier avec `ps` qu'il ne sert pas ce site avant de l'ignorer.
2. **Remettre le vrai `MAILER_DSN`** dans `app.env`.
3. **Copier les données**, avec les commandes de la répétition (étapes 2.1 à 2.3, vérification du `-- Dump completed`, des comptages et de `COPIE IDENTIQUE` comprises), sur une stack vide (`docker compose down --volumes` fait en fin de répétition, ou pour [retenter la bascule](#retenter-la-bascule)).
4. **Démarrer et migrer** (étape 2.4), toujours sans `cron` et toujours en HTTP local.
5. **Recette avant l'ouverture** ([4.1](#41-avant-louverture-du-trafic)), par le port 8080 comme à l'étape 2.5. Au moindre doute : [retour arrière avant l'ouverture](#5-retour-arrière), l'ancienne installation reprend sans perte.
6. **Ouvrir le trafic** :
   * **même serveur**, nginx, PHP-FPM et la base ne servent que cette application : dans `.env`, remettre le domaine dans `SITE_ADDRESS` (à la place de `:80`) et retirer les lignes `HTTP_PUBLISH` et `HTTPS_PUBLISH`, arrêter les anciens services, puis relancer la stack, qui prend les ports 80 et 443 :

     ```shell
     sudo systemctl disable --now nginx php7.4-fpm
     sudo systemctl disable --now mysql   # ou mariadb
     cd /opt/gestion-compte && sudo nano .env && sudo docker compose up -d --wait web php
     ```

   * **même serveur**, qui héberge aussi d'autres sites : ne rien arrêter de ce qui les sert (nginx, PHP-FPM, base). Garder la stack en HTTP local et suivre [Derrière un proxy existant](install.serveur.docker.md#derrière-un-proxy-existant) : ajouter `CADDY_TRUSTED_PROXIES=private_ranges` dans `.env` (et vérifier `TRUSTED_PROXIES` dans `app.env`, étape 1.3), puis recréer les conteneurs, car ces réglages ne sont lus qu'au démarrage : `cd /opt/gestion-compte && sudo docker compose up -d --force-recreate --wait web php`. Sans cela, l'application voit l'adresse IP du pont Docker et le contrôle d'adresse du magasin échoue. Enfin, dans le `server` du site, **remplacer tout le contenu** (`root`, `try_files`, `location /sw/`, `location /uploads/`, `location ~ \.php`, la maintenance) par le seul `location /` de la section [Derrière un proxy existant](install.serveur.docker.md#derrière-un-proxy-existant), en gardant les lignes `listen`, `server_name` et celles du certificat. Ne pas se contenter de remplacer le `location /` existant : `nginx -t` passerait et le site répondrait, mais `/uploads/` et `/sw/` resteraient servis par l'ancienne installation, depuis l'ancien dossier, et les fichiers envoyés après l'ouverture renverraient 404. Puis `sudo nginx -t && sudo systemctl reload nginx`, et vérifier qu'un fichier envoyé est bien servi par la stack, avec l'en-tête de sécurité. Choisir un vrai fichier : `ls` ne montre que des dossiers (`event`, `service`), et un nom de dossier donnerait un 404 qui affiche lui aussi `sandbox`. Le chemin vient de `sudo find /var/www/gestion-compte/public/uploads -type f ! -name .htaccess | head -n 1` (à partir de `uploads/`, par exemple `event/image.png`) ; si le résultat est vide, ce contrôle n'est pas possible. Puis `curl -sI https://<domaine>/uploads/<chemin> | grep -iE '^HTTP|content-security-policy'` doit afficher `200` **et** `sandbox`. Un 404, ou rien, signifie que la requête n'atteint pas la stack ou que le chemin est faux.
   * **nouveau serveur** : d'abord changer les enregistrements DNS : `A` vers l'adresse IPv4 du nouveau serveur et, si le domaine a un enregistrement `AAAA`, le remplacer par l'adresse IPv6 du nouveau serveur, ou le supprimer s'il n'en a pas (sinon les visiteurs IPv6 resteraient sur l'ancien). Attendre que le DNS donne le résultat attendu : `dig A +short <domaine>` doit renvoyer l'adresse IPv4 du nouveau serveur, et `dig AAAA +short <domaine>` son adresse IPv6, ou **rien** si l'enregistrement `AAAA` a été supprimé (quelques minutes avec le TTL abaissé à l'étape 1.2, à condition de l'avoir abaissé sur les deux enregistrements). Si `dig` manque, il s'installe avec le paquet `bind9-dnsutils` (`dnsutils` sur les versions plus anciennes de Debian et d'Ubuntu) : de préférence avant la fenêtre de maintenance. La stack est encore en HTTP local : pendant la propagation, les visiteurs trouvent soit la maintenance de l'ancienne installation, soit des ports fermés, et personne n'écrit. Ensuite seulement, sur le nouveau serveur, défaire les trois réglages provisoires de l'étape 1.4 dans `.env` (le domaine à la place de `:80` dans `SITE_ADDRESS`, les lignes `HTTP_PUBLISH` et `HTTPS_PUBLISH` retirées) et relancer : `cd /opt/gestion-compte && sudo nano .env && sudo docker compose up -d --wait web php`. Caddy obtient alors le certificat aussitôt (suivre `sudo docker compose logs -f web`). Dans l'ordre inverse, ses demandes de certificat échoueraient tant que le DNS pointe ailleurs, et il espacerait ensuite ses nouvelles tentatives, prolongeant la coupure.
7. **Vérifications après l'ouverture** ([4.2](#42-après-louverture-du-trafic)), puis démarrer les tâches planifiées (`sudo docker compose up -d --wait`, qui ajoute `cron`) et annoncer la fin de la maintenance aux membres. **À partir de l'étape 6, les membres écrivent dans la nouvelle base.**

## 4. Recette

### 4.1 Avant l'ouverture du trafic

À l'étape 3.5, stack en HTTP local, sans `cron`. Utiliser des comptes de test et défaire ce qui est créé (une inscription à un créneau, par exemple) : ces écritures restent dans la base qui sert ensuite les membres.

* Connexion d'un membre et d'un administrateur.
* Planning des créneaux, inscription puis désinscription à un créneau.
* Fiche d'un membre (historique, badge, QR code `/sw/…/qr.png`).
* Logo d'un service et image d'un événement (fichiers copiés).
* Envoi d'un e-mail (mot de passe oublié, sur un compte de test) : le vrai `MAILER_DSN` est en place, le message part réellement. Son lien pointe vers `http://<domaine>:8080/…` : il ne sert que pendant la recette. Pendant la répétition, avec `MAILER_DSN=null://null`, aucun e-mail ne part, c'est voulu.

### 4.2 Après l'ouverture du trafic

* Le site répond en HTTPS avec un certificat valide : `curl -sI https://<domaine>/login`.
* Une fois `cron` démarré : `sudo docker compose exec cron supercronic -test /etc/supercronic/crontab` répond `crontab is valid` ; le lendemain, vérifier que les tâches ont tourné (`sudo docker compose logs cron`, une ligne `starting` puis `job succeeded` par exécution).
* Si `ENABLE_PLACE_LOCAL_IP_ADDRESS_CHECK` est activé : vérifier depuis le magasin que l'adresse IP est bien reconnue. Si elle ne l'est pas alors qu'elle l'était avant la migration, et que le magasin et le domaine ont une adresse IPv6 : voir les [prérequis](install.serveur.docker.md#prérequis) (Docker peut remplacer l'adresse des visiteurs IPv6 par celle de son pont). Le signaler dans une issue du projet.

## 5. Retour arrière

Deux situations, selon que le trafic a été ouvert (étape 3.6) ou non.

### Avant l'ouverture du trafic

Valable tant que l'étape 3.6 n'est pas commencée : aucun `systemctl disable`, aucun changement de DNS, aucun `proxy_pass`. La nouvelle stack n'a servi que la recette, en HTTP local, et l'ancienne installation n'a rien perdu : aucune donnée de membre n'est en jeu. Ni nginx, ni PHP-FPM, ni la base de l'ancienne installation n'ont été arrêtés.

1. **Sur le serveur de la stack** :

   ```shell
   cd /opt/gestion-compte && sudo docker compose down   # sans --volumes
   ```

2. **Sur l'ancien serveur** : retirer la maintenance nginx (`sudo systemctl reload nginx`) et réactiver les tâches planifiées, là où elles avaient été suspendues (lignes décommentées, scripts remis à leur place, minuteries réactivées par `sudo systemctl enable --now <nom>.timer`).

Si l'étape 3.6 a été commencée sans aboutir (port déjà pris, erreur dans `.env`…), remettre d'abord en service ce qu'elle a arrêté (`sudo systemctl enable --now nginx php7.4-fpm mysql`, selon ce qui l'a été) et, sur un nouveau serveur, les anciens enregistrements DNS (`A` et `AAAA`), puis appliquer ce qui précède. Un DNS déjà changé ne suffit pas à rendre la stack publique tant qu'elle reste en HTTP local. Si la stack a déjà reçu du trafic public (ports 80 et 443 publiés par la stack, ou `proxy_pass` en place), des membres ont pu écrire dedans : appliquer la section suivante.

Pour retenter la bascule plus tard : [Retenter la bascule](#retenter-la-bascule).

### Après l'ouverture du trafic

Les membres écrivent dans la nouvelle base, dès l'étape 3.6 et avant même la fin de la maintenance. Un retour arrière doit réimporter ces données dans l'ancienne base, dans l'autre sens.

**La nouvelle stack s'arrête en premier** (étape 1), avant tout retour du DNS ou des ports. Sinon, pendant que l'ancienne installation reprend le service, des visiteurs dont le DNS est encore en cache écriraient dans la nouvelle base : deux bases divergentes, dont aucune n'est complète.

1. Arrêter l'application dans la stack et exporter la base (sur le serveur de la stack). **Serveur partagé** : une fois la stack arrêtée, nginx renvoie une erreur 502 aux visiteurs jusqu'à l'étape 4, faute de page de maintenance. Pour en afficher une à la place, remettre d'abord la maintenance (`return 503;`) dans le `server` du site et recharger nginx (`sudo nginx -t && sudo systemctl reload nginx`) :

   ```shell
   cd /opt/gestion-compte
   sudo docker compose stop web php cron
   sudo docker compose exec -T database bash -o pipefail -c 'umask 077; mariadb-dump --single-transaction --routines --triggers -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" | gzip > /backups/retour-arriere.sql.gz || { rm -f /backups/retour-arriere.sql.gz; exit 1; }'
   # doit afficher "-- Dump completed on …" (vérifié dans le conteneur, quel que soit BACKUP_DIR ; sinon le fichier est supprimé)
   sudo docker compose exec -T database bash -o pipefail -c 'gzip -t /backups/retour-arriere.sql.gz && gunzip -c /backups/retour-arriere.sql.gz | tail -n 1 | grep "Dump completed" || { rm -f /backups/retour-arriere.sql.gz; exit 1; }'
   ```

2. **Les fichiers envoyés depuis l'ouverture** (logos, images d'événements) sont à ramener **avant** de supprimer quoi que ce soit sur la nouvelle stack : la base restaurée les référence. `php` est arrêté : `run`, pas `exec`. Si cette commande échoue, ne rien supprimer.

   * **même serveur** :

     ```shell
     sudo bash -o pipefail -c 'docker compose run --rm --no-deps -T php tar -C public/uploads -c . \
         | tar -C /var/www/gestion-compte/public/uploads -x' && echo "COPIE TERMINÉE"
     ```

   * **nouveau serveur** (avec un compte qui peut écrire dans ce dossier de l'ancien serveur) :

     ```shell
     bash -o pipefail -c "sudo docker compose run --rm --no-deps -T php tar -C public/uploads -c . \
         | ssh ancien 'sudo tar -C /var/www/gestion-compte/public/uploads -x'" && echo "COPIE TERMINÉE"
     ```

     Si `sudo` demande un mot de passe sur l'ancien serveur, cette commande échoue (`sudo: a password is required`) : passer par une archive dans le dossier personnel de l'ancien serveur, puis l'extraire en root. Ne lancer la seconde commande qu'après `COPIE TERMINÉE` ; elle supprime l'archive quand l'extraction a réussi. Si la première échoue ou si l'extraction échoue, supprimer `~/uploads.tar` sur l'ancien serveur avant de recommencer :

     ```shell
     bash -o pipefail -c "sudo docker compose run --rm --no-deps -T php tar -C public/uploads -c . \
         | ssh ancien 'umask 077; cat > ~/uploads.tar'" && echo "COPIE TERMINÉE"
     ssh -t ancien 'sudo tar -C /var/www/gestion-compte/public/uploads -x -f ~/uploads.tar && rm ~/uploads.tar'
     ```

   Les fichiers ramenés appartiennent à `www-data` (uid 33 dans les conteneurs). Si PHP-FPM de l'ancienne installation tourne sous un autre compte, lui rendre le dossier : `sudo chown -R <compte>: /var/www/gestion-compte/public/uploads`.

   Comparer ensuite les listes de fichiers, avec les commandes de l'étape 2.3. Le résultat attendu n'est pas le même : `tar -x` ajoute sans rien supprimer, l'ancienne installation garde donc les fichiers supprimés dans la stack depuis l'ouverture. Des lignes `<` (fichiers en trop côté ancienne installation) sont normales et `COPIE IDENTIQUE` peut ne pas s'afficher ; en revanche, il ne doit y avoir **aucune ligne `>`** : ce serait un fichier de la stack qui manque, ou qui diffère, dans l'ancienne installation. Pour ne voir que celles-ci, remplacer la fin de la commande, `&& echo "COPIE IDENTIQUE"`, par `| grep '^>'` : elle ne doit alors rien afficher.

   **Nouveau serveur** : copier aussi `backups/retour-arriere.sql.gz` sur l'ancien serveur, avec la commande de l'étape 2.6 (pas `scp`), les étapes suivantes s'y déroulent. Puis, sur le nouveau serveur, supprimer les conteneurs (`sudo docker compose down`, sans `--volumes`) : un `docker compose up` ultérieur rallumerait `web` et `cron` sur une base devenue obsolète, alors que le DNS pointe de nouveau vers l'ancien serveur.
3. Sur l'ancien serveur, démarrer la base si elle avait été arrêtée à l'étape 3.6 (**même serveur** : la stack doit en outre libérer les ports 80 et 443, avec `sudo docker compose down`, sans `--volumes`), puis importer :

   ```shell
   sudo systemctl enable --now mysql   # ou mariadb, si la base avait été arrêtée
   f=/opt/gestion-compte/backups/retour-arriere.sql.gz
   sudo gzip -t "$f" && sudo bash -o pipefail -c "gunzip -c '$f' | mysql gestion_compte" && echo "IMPORT OK"
   ```

   Si la répétition (étape 2.6) a demandé de retirer la première ligne de l'export, faire de même ici (`| sed '1{/sandbox mode/d}' |` entre `gunzip` et `mysql`).

   **Ne passer à l'étape 4 que si `IMPORT OK` s'affiche.** Sinon, l'ancienne base est peut-être partiellement importée : ne rien remettre en service, ne supprimer aucun fichier (ni `retour-arriere.sql.gz`, ni les volumes de la stack, qui gardent les données), corriger la cause (le message de `mysql`, l'espace disque) et relancer l'import : l'export commence chaque table par `DROP TABLE IF EXISTS` (réglage par défaut de `mariadb-dump`, que la commande de l'étape 5.1 ne change pas), qui remplace donc ce que l'import raté a laissé.

4. Remettre l'ancienne installation en service, une fois l'import réussi : ce qui avait été arrêté à l'étape 3.6 (`sudo systemctl enable --now php7.4-fpm nginx`), le `server` de nginx qui sert de nouveau l'ancienne application (plus de maintenance, plus de `proxy_pass` ; **serveur partagé** : restaurer la copie faite à l'étape 3.1, `sudo cp ~/nginx-<site>.avant-migration /etc/nginx/sites-available/<site>`, puis `sudo nginx -t && sudo systemctl reload nginx`), les tâches planifiées réactivées et, sur un nouveau serveur, les anciens enregistrements DNS (`A` et `AAAA`). Fixer à l'avance un **point de non-retour** (par exemple une semaine sans incident), après lequel l'ancienne installation est désinstallée.
5. **Supprimer `retour-arriere.sql.gz`** sur chaque serveur où il se trouve, une fois l'import réussi (`IMPORT OK`) et l'ancienne installation de nouveau en service : il contient les données personnelles des membres. Seule exception : pour [retenter la bascule](#retenter-la-bascule), le garder jusqu'à la fin de la nouvelle bascule.

### Retenter la bascule

Après l'un ou l'autre retour arrière, une nouvelle bascule repart des réglages de la répétition et d'une stack vide, comme l'exige l'étape 3.3 :

1. **Remettre les trois réglages provisoires** de l'étape 1.4 dans `.env` (`SITE_ADDRESS=:80` à la place du domaine, `HTTP_PUBLISH`, `HTTPS_PUBLISH`), s'ils ont été retirés à l'étape 3.6. Sans eux, la stack reprendrait les ports 80 et 443 : sur le même serveur, nginx les tient de nouveau et elle ne démarre pas (`address already in use`) ; sur un nouveau serveur, elle serait ouverte au public avant la recette.
2. **Après un retour arrière après l'ouverture** : vérifier que l'import de l'étape 5.3 a réussi (`IMPORT OK`), l'ancienne installation servant de nouveau les données écrites dans la stack. L'étape suivante détruit la base de la stack : garder `retour-arriere.sql.gz` jusqu'à la fin de la nouvelle bascule, c'est alors la seule autre copie de ces données.
3. **Vider la stack** : `cd /opt/gestion-compte && sudo docker compose down --volumes`. Sans cela, la copie des fichiers ne serait plus identique (fichiers supprimés entre-temps dans l'ancienne installation) et l'import partirait d'une base déjà remplie.
4. Reprendre la [bascule](#3-bascule-fenêtre-de-maintenance) à l'étape 3.1.

## 6. Après la migration

* Supprimer `backups/migration.sql` **sur chaque serveur** où il a été créé (l'ancien serveur, pour une migration vers un nouveau serveur, n'est pas nettoyé par l'étape 2.7) : il contient les données personnelles des membres et les empreintes de mots de passe, et le retour arrière repart d'un export frais, jamais de celui-ci. Même chose pour `retour-arriere.sql.gz` après un retour arrière.
* Mettre en place les [sauvegardes](install.serveur.docker.md#sauvegardes) : celles de l'ancien serveur (souvent un `mysqldump` dans la crontab) ne couvrent plus la nouvelle base.
* `dploy.sh` ne sert plus : les mises à jour suivent la [procédure Docker](install.serveur.docker.md#mettre-à-jour).
* Une fois le point de non-retour passé, nettoyer l'ancien serveur. Avant de supprimer quoi que ce soit, relever le nom du compte MySQL de l'application avec `sudo mysql -e 'SELECT user, host FROM mysql.user'` (le nom figure aussi dans `DATABASE_URL`, mais ce fichier contient le mot de passe : ne pas l'afficher) : il disparaît avec le `.env`.
  * Garder une archive de `/var/www/gestion-compte`, **lisible par root seulement** : elle contient le `.env` (mots de passe) et les fichiers des membres. `sudo sh -c 'umask 077; tar -czf /root/gestion-compte-ancien.tar.gz -C /var/www gestion-compte'`. Vérifier l'archive (`sudo tar -tzf /root/gestion-compte-ancien.tar.gz > /dev/null && echo "ARCHIVE OK"`) avant de supprimer le dossier : c'est la seule copie des fichiers de l'ancien serveur.
  * Supprimer les anciens exports de la base (ceux de la crontab d'origine, souvent dans `/var/backups` ou le dossier de l'installation) : ils contiennent les données des membres. Retirer aussi de la crontab de `root` et de `www-data` les lignes commentées à l'étape 3.1 (suspension des tâches planifiées).
  * **serveur qui ne sert plus que cette application** : désinstaller PHP, MySQL et nginx ;
  * **serveur partagé** : ne rien désinstaller, nginx, PHP-FPM et la base servent les autres sites. Supprimer seulement la base `gestion_compte` et son compte MySQL (`DROP DATABASE`, `DROP USER`, avec le nom relevé ci-dessus), le pool PHP-FPM dédié s'il y en a un, et les règles nginx propres au site qui ne servent plus.
