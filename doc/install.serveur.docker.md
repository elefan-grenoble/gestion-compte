# Installation sur un serveur avec Docker (production)

Cette installation fait tourner l'espace membre dans quatre conteneurs, à partir d'images construites et publiées par le projet. Elle ne demande ni PHP, ni Composer, ni Node.js, ni MySQL sur le serveur, ni même une copie du dépôt.

```
Internet ──443/80──> web (Caddy, TLS) ──FastCGI──> php (php-fpm) ──> database (MariaDB 10.11)
                                                    cron (supercronic) ──┘
```

| Service | Image | Rôle |
|---|---|---|
| `web` | `ghcr.io/elefan-grenoble/gestion-compte-web` | Caddy : HTTPS (certificat Let's Encrypt obtenu et renouvelé automatiquement), fichiers statiques, transmission du reste à PHP |
| `php` | `ghcr.io/elefan-grenoble/gestion-compte` | PHP 7.4.33 corrigé (CVE-2026-109618 / CVE-2026-109619) et le code de l'application |
| `cron` | même image que `php` | Tâches planifiées (`.docker/prod/crontab`) |
| `database` | `mariadb:10.11.19` (épinglée par digest dans `compose.yaml`) | Base de données, jamais exposée hors de la stack |

Les données persistantes sont dans des volumes Docker : base (`db_data`), fichiers envoyés (`uploads`), sessions (`sessions`, pour que les membres ne soient pas déconnectés à chaque mise à jour), journaux (`logs`), miniatures (`media_cache`) et certificats (`caddy_data`). Les sauvegardes de la base sont écrites dans le dossier `backups/`, à côté de `compose.yaml` (réglable par `BACKUP_DIR`, avec un chemin **sans espace** : les guides ne le protègent pas partout).

Vous migrez une installation existante sans Docker ? Suivez plutôt la [procédure de migration](migration.baremetal-docker.md), qui reprend cette page.

## Prérequis

* Un serveur Linux amd64 ou arm64 avec Docker Engine et le plugin `docker compose` ([installation](https://docs.docker.com/engine/install/)) ; vérifier avec `docker compose version`. Debian 11 n'est plus citée par cette page, mais le dépôt de Docker la sert encore (`bullseye`) et la stack y fonctionne ; Debian 11 n'étant plus maintenue depuis la fin de son support LTS (août 2026), préférer Debian 12 ou plus récent pour un nouveau serveur. 2 Go de mémoire suffisent pour une coopérative de quelques milliers de membres.
* Docker **rootful** (installation standard). Avec Docker rootless, l'application ne voit pas l'adresse IP réelle des visiteurs, ce qui fausse `ENABLE_PLACE_LOCAL_IP_ADDRESS_CHECK`. Même en rootful, les réseaux de la stack n'ont que de l'IPv4 : si le domaine a une adresse IPv6 (enregistrement `AAAA`), Docker peut relayer les connexions IPv6 en remplaçant l'adresse du visiteur par celle de son pont. Si ce contrôle est activé, vérifier depuis le magasin que son adresse est bien reconnue, en IPv6 comme en IPv4.
* Un nom de domaine (par exemple `membres.macoop.fr`) qui pointe vers le serveur, ports 80 et 443 ouverts. Docker ouvre lui-même les ports qu'il publie, **sans passer par le pare-feu de l'hôte** (`ufw` ne les filtre pas) : seuls 80 et 443 sont publiés. Si le serveur a déjà un nginx ou un autre proxy sur ces ports, voir [Derrière un proxy existant](#derrière-un-proxy-existant).
* Un serveur SMTP pour l'envoi des e-mails (`sendmail://` ne fonctionne pas dans un conteneur).

## 1. Récupérer les fichiers

Choisir la version à installer parmi les [releases](https://github.com/elefan-grenoble/gestion-compte/releases) (par exemple `1.48.0`), puis :

```shell
VERSION=1.48.0
sudo mkdir -p /opt/gestion-compte && cd /opt/gestion-compte
base=https://raw.githubusercontent.com/elefan-grenoble/gestion-compte/v${VERSION}
sudo curl -fsSLo compose.yaml ${base}/.docker/prod/compose.yaml
sudo curl -fsSLo .env.dist    ${base}/.docker/prod/.env.dist
sudo curl -fsSLo app.env.dist ${base}/.env.dist
```

Deux fichiers de configuration, à ne pas confondre :

* **`.env`** : la configuration de la stack (version, domaine, mots de passe de la base), lue par `docker compose` ;
* **`app.env`** : la configuration de l'application (le `.env` Symfony habituel), montée en lecture seule dans les conteneurs.

## 2. Configurer la stack

```shell
sudo cp .env.dist .env && sudo chmod 600 .env
sudo nano .env
# Sauvegardes : données personnelles des membres, lisibles par root seulement
# (si vous définissez BACKUP_DIR dans .env, créer ce dossier-là, avec les mêmes droits)
sudo mkdir -m 700 backups
```

Renseigner `APP_VERSION` (sans le `v`), `SITE_ADDRESS` (le domaine), `MARIADB_PASSWORD` et `MARIADB_ROOT_PASSWORD`. Pour générer un mot de passe : `openssl rand -hex 24`. Le mot de passe de la base est repris tel quel dans `DATABASE_URL`, qui est une URL : il ne doit contenir ni `/`, ni `+`, ni `=`, ni `@`, ni `:` (c'est le cas d'un mot de passe en hexadécimal, pas d'un mot de passe en base64).

Le fuseau horaire est celui de Paris (`Europe/Paris`), pour les conteneurs comme pour PHP. Une coopérative située ailleurs le change avec `TZ` dans `.env` (un nom de la base des fuseaux : `America/Cayenne`, `Indian/Reunion`…), **dès l'installation** : les dates sont enregistrées en base sans fuseau, et un changement ultérieur décalerait la lecture de toutes celles déjà enregistrées.

## 3. Configurer l'application

```shell
sudo cp app.env.dist app.env
sudo chown root:33 app.env && sudo chmod 640 app.env
sudo nano app.env
```

`33` est le groupe `www-data` des conteneurs, qui doit pouvoir lire ce fichier. Sur l'hôte, c'est aussi souvent le groupe `www-data` : sur un serveur qui fait tourner d'autres services web, tout processus de ce groupe peut lire les mots de passe de `app.env` (constaté : un autre site PHP-FPM de la machine, en `www-data`, le lisait). Sur un tel serveur, fermer aussi le dossier de la stack à tout le monde sauf aux administrateurs, pour que `www-data` ne puisse plus y entrer : `sudo chgrp sudo /opt/gestion-compte && sudo chmod 750 /opt/gestion-compte` (`sudo` est le groupe des administrateurs sous Debian et Ubuntu ; adapter si le compte d'administration est dans un autre groupe). Docker, qui monte le fichier en root, n'est pas gêné, et les `cd /opt/gestion-compte` de ces guides restent possibles pour ce compte. Ne pas mettre `700` : un compte non root ne pourrait plus entrer dans le dossier.

Les réglages propres à cette installation (`APP_ENV=prod` et `APP_DEBUG=0` sont imposés par l'image, leur valeur dans `app.env` est ignorée) :

```ini
APP_SECRET=<openssl rand -hex 32>
# Clé des badges : ne plus la changer une fois des badges imprimés
SWIPE_CARD_SECRET=<openssl rand -hex 32>
# Hôte "database", identifiants de .env, version exacte du serveur
DATABASE_URL="mysql://gestion_compte:<MARIADB_PASSWORD>@database:3306/gestion_compte?serverVersion=mariadb-10.11.19&charset=utf8mb4"
MAILER_DSN=smtp://utilisateur:motdepasse@smtp.example.org:587
ROUTER_REQUEST_CONTEXT_HOST=membres.macoop.fr
ROUTER_REQUEST_CONTEXT_SCHEME=https
```

`serverVersion` doit correspondre au serveur réel : l'application ne se connecte pas à la base au démarrage pour la deviner. Le reste du fichier (nom de la coopérative, e-mails, fonctionnalités…) se règle comme pour toute installation : voir les commentaires de `app.env.dist`.

### Mots de passe dans des fichiers (facultatif)

Les mots de passe et les clés peuvent être rangés chacun dans son propre fichier plutôt que dans `app.env`, par exemple pour les gérer en [secrets Docker](https://docs.docker.com/compose/how-tos/use-secrets/). La convention est celle des images officielles de MariaDB ou de PostgreSQL : la variable `<NOM>_FILE` donne le chemin du fichier dans le conteneur, et le contenu du fichier remplace la valeur de `<NOM>` dans `app.env`. Les retours à la ligne en fin de fichier sont ignorés, et un fichier vide est refusé.

Variables concernées : `APP_SECRET`, `DATABASE_URL`, `MAILER_DSN`, `OIDC_CLIENT_SECRET`, `SWIPE_CARD_SECRET`, `HELLOASSO_CLIENT_SECRET`, `IGLOOHOME_CLIENT_SECRET`, `SUPER_ADMIN_INITIAL_PASSWORD` et `LOGGING_MATTERMOST_URL`.

Exemple pour `DATABASE_URL`, dans un fichier `compose.override.yaml` placé à côté de `compose.yaml` (`docker compose` le lit de lui-même) :

```yaml
services:
  php: &secrets
    environment:
      DATABASE_URL_FILE: /run/secrets/database_url
    secrets: [database_url]
  cron: *secrets

secrets:
  database_url:
    file: ./secrets/database_url
```

```shell
sudo mkdir -m 750 secrets
sudo nano secrets/database_url
sudo chown root:33 secrets/database_url && sudo chmod 640 secrets/database_url
```

Le fichier est monté tel quel : comme `app.env`, il doit être lisible par le groupe `33`. La ligne `DATABASE_URL` peut alors être retirée d'`app.env`. Ne pas donner à la fois `<NOM>` et `<NOM>_FILE` dans `environment:` : les conteneurs `php` et `cron` refusent de démarrer, comme pour un fichier absent, illisible ou vide, avec le nom de la variable dans le message (`sudo docker compose logs php`).

## 4. Démarrer

```shell
sudo docker compose pull
sudo docker compose up -d --wait
sudo docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
```

Créer le super administrateur en ligne de commande, avec les identifiants `SUPER_ADMIN_USERNAME` / `SUPER_ADMIN_INITIAL_PASSWORD` d'`app.env` (le mot de passe est à changer à la première connexion ; la page `/user/install_admin` ne crée plus le super administrateur d'une instance neuve) :

```shell
sudo docker compose exec php php bin/console app:user:install_super_admin
```

Puis suivre le [guide de mise en route](start.md).

Si `pull` ne trouve pas une image (`manifest unknown`, `not found`), vérifier `APP_VERSION` dans `.env` : le numéro d'une [release](https://github.com/elefan-grenoble/gestion-compte/releases) existante, sans le `v`. **Ne pas lancer `docker compose build`**, même si `docker compose` le propose : il construirait sur le serveur, pendant de longues minutes, une image qui n'est pas celle publiée par le projet (voir [Construire les images soi-même](#construire-les-images-soi-même) pour les seuls cas où c'est voulu, et pour la mise à jour avec des images construites sur place, où `pull` ne trouve rien par construction).

En cas de problème : `sudo docker compose ps` et `sudo docker compose logs <service>`. Le premier démarrage de `web` peut prendre quelques dizaines de secondes, le temps d'obtenir le certificat.

## Mettre à jour

Avant chaque mise à jour, lire les notes de version, puis procéder **par étapes**, en ne passant à la suivante que si la précédente s'est bien terminée.

1. **Indiquer la nouvelle version** : `APP_VERSION` dans `.env` (sans le `v`).

   ```shell
   cd /opt/gestion-compte
   sudo nano .env
   ```

2. **Préparer et arrêter l'application.** Les commandes sont chaînées : la première qui échoue arrête les suivantes. Le `compose.yaml` actuel est gardé pour un retour arrière, et les nouvelles images sont téléchargées avant toute coupure. Le site est coupé à partir de `stop`, qui arrête aussi `php` : une requête déjà transmise par `web` pourrait sinon écrire après la sauvegarde.

   ```shell
   sudo cp compose.yaml compose.yaml.precedent \
       && sudo curl -fsSLo compose.yaml https://raw.githubusercontent.com/elefan-grenoble/gestion-compte/v<VERSION>/.docker/prod/compose.yaml \
       && sudo docker compose pull \
       && sudo docker compose stop web php cron
   ```

   Avec des [images construites soi-même](#construire-les-images-soi-même), `pull` échoue : suivre le paragraphe « Mises à jour avec ces images » de cette section (reconstruire au nouveau tag, `compose.yaml` pris dans la copie du dépôt, chaîne sans `pull`).

3. **Sauvegarder la base**, avec la commande de [Sauvegardes](#sauvegardes). L'application est arrêtée : la sauvegarde contient toutes les données, rien ne peut plus être écrit après elle. Ne continuer que si elle affiche `SAUVEGARDE OK`.
4. **Migrer et redémarrer**, chaîné de la même façon :

   ```shell
   sudo docker compose up -d --wait php \
       && sudo docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction \
       && sudo docker compose up -d --wait
   ```

   `web` et `cron` ne redémarrent qu'une fois le schéma à jour, de sorte que le nouveau code ne sert jamais de requête sur l'ancien schéma. Le site reste coupé de `stop` jusqu'à la fin de cette étape : le temps de la sauvegarde et des migrations (quelques minutes au plus, sauf base très volumineuse ou migration lourde).

Si une commande échoue, les suivantes ne sont pas lancées. Selon l'endroit de l'échec :

* **Ne pas relancer un simple `sudo docker compose up -d --wait`** entre `stop` et la réussite de `migrate` : il démarrerait `web` et `cron` avec le nouveau code sur l'ancien schéma, ce que ces étapes évitent. Seule exception : le retour arrière ci-dessous, qui remet d'abord l'ancienne version.
* **Échec à l'étape 2** (`cp`, `curl`, `pull` ou `stop`) : la base n'a pas été touchée. Corriger la cause (pour `curl` ou `pull` qui ne trouvent pas la version : vérifier `APP_VERSION`, voir [Démarrer](#4-démarrer), et ne pas lancer `build`), puis reprendre la chaîne **à partir de la commande qui a échoué** ; ou renoncer, avec le retour arrière sans restauration.
* **Échec de la sauvegarde (étape 3)** : l'application est arrêtée, le site coupé. Corriger la cause (le message d'erreur, l'espace disque) et refaire l'étape 3 ; ou renoncer, avec le retour arrière sans restauration.
* **Échec du démarrage de `php` (étape 4)** : `migrate` n'a pas été lancée. Corriger la cause et reprendre la chaîne à partir de cette commande ; ou retour arrière sans restauration.
* **`migrate` a échoué ou a été interrompue** (connexion coupée, par exemple) : retour arrière ci-dessous, avec restauration. Vérifier d'abord que la chaîne est bien terminée : dans `tmux` ou `screen`, ou si la connexion s'est coupée sans tuer la session, elle peut continuer et son dernier `up -d --wait` démarrerait `web` et `cron` pendant la restauration (`ps aux | grep '[d]ocker compose'` ne doit plus rien montrer ; les crochets évitent que `grep` se trouve lui-même).
* **Seule la dernière commande échoue** (`web` ne devient pas sain), donc `migrate` a réussi et le schéma est à jour : `sudo docker compose ps` pour voir ce qui tourne, corriger la cause, puis relancer `sudo docker compose up -d --wait`. `cron` ne dépend que de la base : il peut déjà tourner pendant que `web` est en échec. Pour renoncer à ce stade, le retour arrière ci-dessous (avec restauration) s'applique aussi : les écritures faites depuis la sauvegarde (par `cron`, ou par des visiteurs si `web` a démarré) sont alors perdues.

**Retour arrière** : remettre l'ancienne `APP_VERSION` dans `.env` et l'ancien fichier (`sudo cp compose.yaml.precedent compose.yaml`), puis :

* si la commande `migrate` n'a **pas été lancée** (l'ancien code retrouve l'ancien schéma) : `sudo docker compose up -d --wait` ;
* si `migrate` a été lancée, **même si elle a échoué** : le schéma peut être partiellement modifié (MariaDB ne rend pas ces changements transactionnels) et l'ancien code ne connaît pas le nouveau. Restaurer la sauvegarde de l'étape 3 (voir [Restaurer une sauvegarde](#restaurer-une-sauvegarde), qui arrête puis relance l'application). L'application étant arrêtée depuis cette sauvegarde, aucune donnée n'est perdue, sauf dans le dernier cas ci-dessus.

Vérifier l'origine d'une image (facultatif, nécessite la CLI `gh`) :

```shell
gh attestation verify oci://ghcr.io/elefan-grenoble/gestion-compte:<VERSION> \
    --repo elefan-grenoble/gestion-compte \
    --signer-workflow elefan-grenoble/gestion-compte/.github/workflows/docker-images.yml
```

`--signer-workflow` exige que l'image ait été attestée par le workflow de publication du projet, et non par n'importe quel workflow de l'organisation.

## Exploitation

| Besoin | Commande (depuis `/opt/gestion-compte`) |
|---|---|
| État des services | `sudo docker compose ps` |
| Journaux | `sudo docker compose logs -f web php cron` |
| Journal de l'application | `sudo docker compose exec php tail -f var/log/prod.log` |
| Commande Symfony | `sudo docker compose exec php php bin/console <commande>` |
| Console SQL | `sudo docker compose exec database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'` |
| Tâches planifiées | `sudo docker compose logs cron` (horaires dans `.docker/prod/crontab`) |
| Version et commit de l'image en service | `sudo docker inspect --format '{{index .Config.Labels "org.opencontainers.image.version"}} {{index .Config.Labels "org.opencontainers.image.revision"}}' $(sudo docker compose images -q php)` |

Les commandes tournent sous l'utilisateur `www-data` des conteneurs : pas besoin de `-u`.

### Sauvegardes

Aucune sauvegarde automatique n'est incluse. La commande de sauvegarde de la base écrit le fichier **depuis le conteneur**, dans `backups/` (à côté de `compose.yaml`, réglable par `BACKUP_DIR`) : pas de redirection à faire en root sur l'hôte. Avec `pipefail`, elle échoue si `mariadb-dump` échoue, et supprime alors le fichier commencé : sinon, un fichier vide ou tronqué resterait dans le dossier, avec le nom d'une sauvegarde.

Elle vérifie ensuite le fichier **dans le conteneur** (le même chemin que celui de la restauration, quel que soit `BACKUP_DIR`) : une sauvegarde complète se termine par une ligne `-- Dump completed`. Un fichier qui ne passe pas cette vérification est supprimé lui aussi.

```shell
cd /opt/gestion-compte
f=gestion-compte-$(date +%F-%H%M%S).sql.gz
sudo docker compose exec -T -e f="$f" database bash -o pipefail -c 'umask 077; mariadb-dump --single-transaction --routines --triggers -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" | gzip > "/backups/$f" || { rm -f "/backups/$f"; exit 1; }' \
    && sudo docker compose exec -T -e f="$f" database bash -o pipefail -c 'gzip -t "/backups/$f" && gunzip -c "/backups/$f" | tail -n 1 | grep "Dump completed" || { rm -f "/backups/$f"; exit 1; }' \
    && echo "SAUVEGARDE OK : $f" || echo "SAUVEGARDE ÉCHOUÉE"
```

Les fichiers ne sont lisibles que par root (`umask 077`) : ils contiennent les données personnelles des membres et les empreintes de mots de passe.

Pour l'automatiser, une ligne dans la crontab de root (`sudo crontab -e`), avec les `%` échappés. Elle fait la même sauvegarde et la même vérification, et supprime le fichier si l'une des deux échoue ; la rétention ne tourne qu'après une sauvegarde réussie. Si `BACKUP_DIR` est défini dans `.env`, remplacer `backups/` dans le `find` par ce dossier, **en gardant les guillemets** (un chemin qui contient un espace s'en passerait mal) : la rétention doit s'appliquer au dossier réellement monté sur `/backups`, sinon les dumps s'accumulent jusqu'à remplir le disque :

```
30 3 * * * cd /opt/gestion-compte && docker compose exec -T database bash -o pipefail -c 'f=/backups/gestion-compte-$(date +\%F).sql.gz; umask 077; mariadb-dump --single-transaction --routines --triggers -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" | gzip > "$f" && gunzip -c "$f" | tail -n 1 | grep -q "Dump completed" || { rm -f "$f"; exit 1; }' && find "backups/" -name '*.sql.gz' -mtime +30 -delete
```

Un échec n'est signalé que par le courrier que cron envoie à root : vérifier qu'il arrive bien quelque part (`MAILTO` dans la crontab), ou contrôler régulièrement la date du dernier fichier.

Les fichiers envoyés (logos, images d'événements), dans le même dossier que les dumps (si `BACKUP_DIR` est défini dans `.env`, remplacer `backups/` par sa valeur). L'archive est créée par l'image de l'application, sans autre image à télécharger, dans un conteneur temporaire qui tourne en `www-data` ; le fichier est écrit sur l'hôte, lisible par root seulement, et supprimé si l'archive échoue :

```shell
cd /opt/gestion-compte
sudo bash -c 'umask 077; f=backups/gestion-compte-uploads-$(date +%F).tar.gz; docker compose run --rm --no-deps -T php tar -C public/uploads -cz . > "$f" && gzip -t "$f" || { rm -f "$f"; exit 1; }' \
    && echo "SAUVEGARDE DES FICHIERS OK" || echo "SAUVEGARDE DES FICHIERS ÉCHOUÉE"
```

Copier ensuite le dossier des sauvegardes (`backups/`, ou `BACKUP_DIR` s'il est défini dans `.env`) hors du serveur : une sauvegarde sur la même machine ne protège pas d'une panne de disque.

### Restaurer une sauvegarde

Une restauration **remplace** la base : les données écrites depuis la sauvegarde sont perdues. Deux précautions en découlent :

* l'application est **arrêtée** pendant l'opération : sinon des requêtes ou des tâches planifiées écriraient dans une base à moitié restaurée, ou verraient leurs écritures écrasées ;
* la base est **vidée** avant l'import : importer par-dessus laisserait en place les tables créées par une migration postérieure à la sauvegarde, et la migration suivante échouerait en voulant les recréer.

Avec `f` le fichier à restaurer (dans le dossier des sauvegardes), lancer les commandes **une par une** :

```shell
cd /opt/gestion-compte
f=gestion-compte-<date>.sql.gz

# 1. Vérifier l'archive : une archive tronquée s'importerait à moitié sans erreur visible.
#    Doit afficher "-- Dump completed on …" puis ARCHIVE OK : sinon, s'arrêter là.
sudo docker compose exec -T -e f="$f" database bash -o pipefail -c 'gzip -t "/backups/$f" && gunzip -c "/backups/$f" | tail -n 1 | grep "Dump completed"' \
    && echo "ARCHIVE OK" || echo "ARCHIVE INVALIDE"

# 2. Arrêter l'application (la base reste démarrée)
sudo docker compose stop web php cron

# 3. Garder l'état actuel : l'étape 4 le détruit. Ne continuer que si ÉTAT ACTUEL GARDÉ s'affiche
#    (si la base est inutilisable, il n'y a rien à garder : passer à l'étape 4 est alors un choix assumé).
g=avant-restauration-$(date +%F-%H%M%S).sql.gz
sudo docker compose exec -T -e f="$g" database bash -o pipefail -c 'umask 077; mariadb-dump --single-transaction --routines --triggers -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" | gzip > "/backups/$f" || { rm -f "/backups/$f"; exit 1; }' \
    && sudo docker compose exec -T -e f="$g" database bash -o pipefail -c 'gzip -t "/backups/$f" && gunzip -c "/backups/$f" | tail -n 1 | grep "Dump completed" || { rm -f "/backups/$f"; exit 1; }' \
    && echo "ÉTAT ACTUEL GARDÉ : $g" || echo "SAUVEGARDE ÉCHOUÉE"

# 4. Vider la base puis importer (pipefail : une erreur de décompression fait échouer l'import)
sudo docker compose exec -T -e f="$f" database bash -o pipefail -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS $MARIADB_DATABASE; CREATE DATABASE $MARIADB_DATABASE" && gunzip -c "/backups/$f" | mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"'

# 5. Relancer l'application, seulement si l'import s'est bien terminé
sudo docker compose up -d --wait
```

Si l'import échoue, la base est vide, partielle ou absente : ne pas relancer l'application, corriger la cause (le message d'erreur de `mariadb`) et reprendre à l'étape 4, qui repart d'une base vide dans tous ces cas.

## Derrière un proxy existant

Si un nginx (ou un autre proxy) occupe déjà les ports 80 et 443 et gère le TLS, Caddy écoute seulement en local et en HTTP. Dans `.env`, remplacer la valeur de `SITE_ADDRESS` (une seule ligne `SITE_ADDRESS`) et ajouter les autres. Les lignes `HTTP_PUBLISH` et `HTTPS_PUBLISH` de `.env.dist` sont commentées avec les valeurs par défaut, `80` et `443` : les décommenter sans changer leur valeur laisserait Caddy sur les ports 80 et 443, qui sont pris. Il faut aussi remplacer la valeur :

```ini
SITE_ADDRESS=:80
HTTP_PUBLISH=127.0.0.1:8080
HTTPS_PUBLISH=127.0.0.1:8443
CADDY_TRUSTED_PROXIES=private_ranges
```

Dans `app.env`, faire confiance au proxy pour l'adresse IP des visiteurs (les réseaux Docker), et n'accepter que le nom de domaine du site :

```ini
TRUSTED_PROXIES=172.16.0.0/12,192.168.0.0/16,10.0.0.0/8
TRUSTED_HOSTS='^membres\.macoop\.fr$'
```

`TRUSTED_HOSTS` est **indispensable** dans ce mode. Avec `SITE_ADDRESS=:80`, Caddy accepte n'importe quel nom d'hôte, et nginx transmet celui que le visiteur envoie (`$host`) quand son `server` est celui par défaut. L'application construit les liens de ses e-mails à partir de ce nom : un attaquant qui demande la réinitialisation du mot de passe d'un membre avec `Host: site-pirate.example` lui ferait envoyer un lien, jeton compris, vers son propre site. Sans proxy, rien à faire : Caddy ne répond qu'au domaine de `SITE_ADDRESS`.

Et côté nginx, **remplacer** les en-têtes `X-Forwarded-*` reçus par les valeurs connues du proxy, au lieu de les transmettre ou de les compléter (`$proxy_add_x_forwarded_for`). Sinon, un visiteur dont l'adresse est dans ces plages (le réseau local du magasin, par exemple) pourrait annoncer n'importe quelle adresse et contourner `ENABLE_PLACE_LOCAL_IP_ADDRESS_CHECK`, et n'importe quel visiteur pourrait choisir le port des liens générés :

```nginx
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $remote_addr;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header X-Forwarded-Port $server_port;
    client_max_body_size 32m;
}
```

Si nginx est lui-même derrière un autre proxy ou un répartiteur de charge, ces valeurs sont celles de ce dernier saut : les adapter (adresse du visiteur et port public transmis par le proxy amont, à condition de lui faire confiance).

Ce `location` doit se trouver dans le `server` du site, qui ne répond qu'à son domaine (`server_name membres.macoop.fr;`). Caddy écoutant sur `:80`, il accepte n'importe quel nom : c'est nginx qui doit écarter les autres. Pour chaque adresse et port d'écoute, nginx envoie les noms inconnus au `server` marqué `default_server`, ou à défaut au premier `server` déclaré : peut-être celui de l'application.

Avant d'ajouter un `server` qui écarte ces noms, relever la configuration existante (`sudo nginx -T | grep -nE 'listen|server_name'`) :

* **un `default_server` existe déjà** sur ces adresses et ports : ne pas en déclarer un second (nginx refuserait la configuration au rechargement). Vérifier qu'il ne transmet rien à l'application, et lui faire fermer la connexion s'il ne sert à rien d'autre ;
* **d'autres sites** sont servis par ce nginx : celui qui reçoit aujourd'hui les noms inconnus (le premier déclaré) peut en dépendre sans que ce soit voulu, pour un alias absent de son `server_name` par exemple. Ajouter d'abord ces noms à son `server_name`, sinon ils ne répondront plus ;
* **reprendre les mêmes `listen`** que le site : s'il écoute sur une adresse précise (`listen 192.0.2.10:443 ssl;`), le `server` qui écarte les noms inconnus doit écouter sur cette même adresse. Un `listen 443` générique ne devient pas le serveur par défaut de `192.0.2.10:443`.

Pour un site qui écoute sur toutes les adresses, ce `server` ferme la connexion sans répondre (`444`) :

```nginx
server {
    listen 80 default_server;
    listen 443 ssl default_server;
    # avec IPv6 : listen [::]:80 default_server; et listen [::]:443 ssl default_server;
    server_name _;
    ssl_reject_handshake on;  # nginx 1.19.4 ou plus récent : pas de certificat à fournir
    return 444;
}
```

`ssl_reject_handshake` refuse la connexion TLS d'un client qui annonce un nom inconnu ; `return 444` traite le client qui annonce le bon nom puis envoie un autre `Host`. L'application répond elle-même `400` à un `Host` refusé (`TRUSTED_HOSTS`) ou mal formé, mais ce filtrage évite de faire travailler PHP pour des requêtes qui ne la visent pas (robots qui parcourent les adresses IP, par exemple).

Vérifier puis recharger : `sudo nginx -t && sudo systemctl reload nginx`. Ensuite, `curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: inconnu.example' http://membres.macoop.fr/` doit afficher `000` (connexion fermée), le site doit répondre normalement, et les autres sites de ce nginx aussi.

## Construire les images soi-même

Pour un fork ou sans accès à `ghcr.io`, les images se construisent depuis une copie du dépôt (compter 10 à 15 minutes, PHP est recompilé) :

```shell
sudo git clone -b v<VERSION> https://github.com/elefan-grenoble/gestion-compte.git /opt/gestion-compte-src
cd /opt/gestion-compte-src
# Image de base de PHP : celle, épinglée par digest, que le projet publie (même version que celle construite)
base=$(sed -n 's/^ *PHP_BASE_IMAGE: *//p' .docker/prod/compose.yaml | head -n 1)
sudo docker build -f .docker/Dockerfile --target prod --build-arg PHP_BASE_IMAGE="$base" -t gestion-compte:<VERSION> . \
    && sudo docker build -f .docker/Dockerfile --target web --build-arg PHP_BASE_IMAGE="$base" -t gestion-compte-web:<VERSION> . \
    && echo "CONSTRUCTION OK" || echo "CONSTRUCTION ÉCHOUÉE"
```

Ne continuer que si `CONSTRUCTION OK` s'affiche. Les deux commandes sont chaînées : si la première échoue, la seconde n'est pas lancée. Mettre alors `APP_IMAGE=gestion-compte` et `WEB_IMAGE=gestion-compte-web` dans `.env`. Garder `.env` et `app.env` **hors** de la copie du dépôt (ici dans `/opt/gestion-compte`) : tout ce qui est dans la copie est envoyé au build (`.dockerignore` écarte les fichiers `.env` connus, mais pas un nom inattendu).

**Mises à jour avec ces images** : `docker compose pull` ne trouve rien (les images n'existent que sur ce serveur) et Compose propose `docker compose build` : ne pas le lancer, il construirait avec un contexte qui n'est pas la copie du dépôt. À la place, avant l'étape 2 de [Mettre à jour](#mettre-à-jour), indiquer la nouvelle `APP_VERSION` dans `.env` (étape 1), mettre à jour la copie (`sudo git -C /opt/gestion-compte-src fetch --tags && sudo git -C /opt/gestion-compte-src checkout v<VERSION>` : `/opt` appartient à root), reconstruire les deux images au nouveau tag avec les commandes ci-dessus, puis, dans la chaîne de l'étape 2 : prendre `compose.yaml` dans cette copie (`sudo cp /opt/gestion-compte-src/.docker/prod/compose.yaml compose.yaml`, à la place du `curl`) et **retirer `docker compose pull`**.

## Sécurité

* PHP-FPM et la base ne sont accessibles que depuis les conteneurs de la stack ; seul Caddy publie des ports. La base est sur un réseau sans accès à Internet.
* Tous les conteneurs de l'application tournent sans privilèges (`www-data`, `nobody` pour Caddy, aucune capability).
* Seul `public/index.php` est exécuté : un fichier PHP déposé dans `public/uploads/` est refusé, jamais exécuté ni affiché. Les fichiers envoyés sont servis avec `Content-Security-Policy: sandbox` : un fichier HTML ou SVG déposé ne peut pas exécuter de script dans le domaine de l'application.
* Les journaux des conteneurs sont limités à 5 fichiers de 10 Mo par service.
* PHP 7.4 est en fin de vie : l'image corrige CVE-2026-109618 / CVE-2026-109619, mais la montée vers un PHP maintenu reste indispensable.
