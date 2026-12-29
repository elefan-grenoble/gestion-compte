

# Mettre à jour à la version 2.0

La version 2.0 embarque la mise à jour du framework Symfony dans sa version 4 (anciennement version 3).

⚠️ Avant de commencer, il est fortement recommandé de faire une sauvegarde complète de votre base de données et de votre fichier `parameters.yml`.


## PHP 8.3

La version 2.0 exige PHP 8.3 (la 1.47 tournait sur PHP 7.4, qui n'est plus maintenu). Sur un serveur resté en 7.4, `composer install` s'arrête avec le message `requires php ^8.3`.

* **Installation avec Docker** : rien à faire, PHP 8.3 est dans l'image. C'est aussi une bonne occasion de [migrer vers Docker](migration.baremetal-docker.md).
* **Installation sans Docker** : installer PHP 8.3 **à côté** de la 7.4, que la 1.47 continue d'utiliser jusqu'à la bascule. Sur Ubuntu 24.04, ou sur Debian avec le dépôt [deb.sury.org](https://deb.sury.org/) :

  ```shell
  sudo apt install php8.3-fpm php8.3-cli php8.3-curl php8.3-gd php8.3-intl php8.3-mbstring php8.3-mysql php8.3-xml
  sudo update-alternatives --set php /usr/bin/php7.4
  ```

  La seconde commande est nécessaire : l'installation fait passer la commande `php` en 8.3, alors que les tâches planifiées de la 1.47 s'en servent encore.

  Puis, pour la 2.0 seulement :
  1. dans nginx, faire pointer `fastcgi_pass` vers le php-fpm 8.3 (par exemple `unix:/run/php/php8.3-fpm.sock`) ;
  2. reporter dans `/etc/php/8.3/` les réglages faits pour la 7.4 (`date.timezone`, `memory_limit`, pool php-fpm) et le [durcissement recommandé](install.serveur.md#sécurité-php-cve-2026-109618--cve-2026-109619) ;
  3. dans `.env`, mettre `PHP_SERVICE_NAME='php8.3-fpm'` ;
  4. tant que la 1.47 est en service, écrire `php8.3` à la place de `php` dans les commandes de ce guide et du [guide d'installation](install.serveur.md) (pour Composer : `php8.3 "$(command -v composer)" install`) ;
  5. à la bascule seulement, passer la commande `php` en 8.3, dont se sert la crontab : `sudo update-alternatives --set php /usr/bin/php8.3`. Pour revenir en 1.47, la remettre sur `/usr/bin/php7.4`. Si une autre application du serveur a besoin de `php` en 7.4, garder plutôt `php8.3` dans ces commandes, et l'écrire aussi dans la crontab.


## Fichier de paramètres

Auparavant, vos paramètres se trouvaient dans un fichier `parameters.yml`.

À partir de la version 2.0 (Symfony 4), ce fichier s'appelle `.env` et se présente légèrement différemment.

Process :
1. copiez le fichier [`.env.dist`](https://github.com/elefan-grenoble/gestion-compte/blob/main/.env.dist) et renommez-le `.env`
2. pour chacune des variables ce nouveau fichier `.env` :
  - consultez votre fichier `parameters.yml` et trouvez cette variable (même nom, en minuscules)
  - reportez la valeur de l'ancienne variable, si la nouvelle n'a pas encore la bonne valeur


### Configuration des mails

La nouvelle variable de configuration `MAILER_DSN` n'existait pas dans la version 1.47.2.

Pour continuer à envoyer les mails en SMTP, il faut définir `MAILER_DSN` avec la valeur suivante :

```env
MAILER_DSN=smtp://${mailer_user}:${mailer_password}@${mailer_host}:${mailer_port}
```

(`${mailer_user}`, `${mailer_password}`, `${mailer_host}`, `${mailer_port}` sont les noms des anciennes configurations dans `parameters.yml`.)


### Clé des badges (`SWIPE_CARD_SECRET`)

Les QR codes des badges, et certains liens envoyés par mail, dépendent d'une clé. Elle a changé de nom :

| Version | Clé |
|---------|-----|
| 1.47 | `secret`, dans `parameters.yml` |
| 2.0 | `SWIPE_CARD_SECRET`, dans `.env` |

**Recopiez la valeur de `secret` dans `SWIPE_CARD_SECRET`**, entre apostrophes :

```env
SWIPE_CARD_SECRET='<valeur de secret dans parameters.yml>'
```

Avec une autre valeur, les QR codes déjà imprimés ne connectent plus leur titulaire et les liens déjà envoyés ne fonctionnent plus. Le code-barres des badges et le lecteur de badges ne sont pas concernés : ils utilisent le numéro en clair.

Pendant la recette, scannez le QR code d'un ancien badge : il doit connecter son titulaire.

**Si la page d'administration signale une valeur d'exemple**, la clé n'est pas propre à votre coopérative (`<change-me>`, l'ancienne valeur de `.env.dist`, ou celle du `parameters.yml` fourni avec la 1.47). L'application fonctionne quand même et rien ne change tout seul. Il est recommandé de la remplacer, au moment qui vous convient :

1. prévoyez de réimprimer les badges qui portent un QR code, et prévenez leurs titulaires ;
2. mettez dans `SWIPE_CARD_SECRET` une valeur propre à votre instance (`openssl rand -hex 32`) ;
3. réimprimez les badges : le numéro et le code-barres ne changent pas, seul le QR code est différent.

Sur une instance où aucun badge n'est imprimé, changez-la tout de suite.


### Cas particulier des variables de configuration avec une valeur `null`

Il est possible que votre fichier `parameters.yml` contienne des variables définies à `null`, par exemple :

```yml
time_log_saving_shift_free_min_time_in_advance_days: null
```

Dans le nouveau fichier `.env`, définir une variable à `null` se fait en omettant de définir la ligne.

Vous pouvez commenter ou supprimer la ligne qui porte cette variable dans votre fichier `.env` :

```env
# TIME_LOG_SAVING_SHIFT_FREE_MIN_TIME_IN_ADVANCE_DAYS=null
```

Les variables concernées sont les suivantes :
- `TIME_LOG_SAVING_SHIFT_FREE_MIN_TIME_IN_ADVANCE_DAYS`
- `MAX_TIME_IN_ADVANCE_TO_BOOK_EXTRA_SHIFTS`
- `HELLOASSO_*`
- `IGLOOHOME_*`


## Correctifs de sécurité : actions avant la mise en production

Les correctifs de sécurité issus de la suite de tests changent des comportements visibles. À faire pour chaque instance :

1. **Clients OAuth** (Nextcloud, GitLab, tout client qui appelle `/api/*`) : `/api/*` n'accepte plus le cookie de session, seulement un jeton `Authorization: Bearer` ; une session de navigateur ou un anonyme reçoit 401. Avant la mise en production, vérifiez sur une instance de test que chaque client obtient un jeton (`/oauth/v2/token`), passe la page d'autorisation et lit `/api/*`.
2. **Super admin d'une nouvelle installation** : il se crée par `php bin/console app:user:install_super_admin` (variables `SUPER_ADMIN_USERNAME` et `SUPER_ADMIN_INITIAL_PASSWORD`) ; la page `/user/install_admin` ne le crée plus. La commande refuse `'<change-me>'` (valeur de `.env.dist`), `password`, `changeme`, `admin` et le vide. Sans effet sur une instance déjà installée.
3. **Fichier `.env`** : vérifiez que `SUPER_ADMIN_INITIAL_PASSWORD` ne vaut pas `password` (ancienne valeur de `.env.dist`). Si `APP_SECRET` vaut encore la valeur d'exemple de `.env.dist`, régénérez-le (`openssl rand -hex 32`) ; les sessions en cours seront invalidées.
4. **nginx** : ajoutez la règle qui interdit l'exécution de scripts dans `/uploads/` (voir le [guide d'installation sur serveur](install.serveur.md#nginx)). Avec Apache, `public/uploads/.htaccess` s'en charge.
5. **Rôles des membres** : l'ajout et le retrait d'un rôle se font désormais par formulaire (POST, avec jeton CSRF) ; d'éventuels liens directs vers `/user/{id}/addRole/…` ou `/user/{id}/removeRole/…` ne fonctionnent plus.
6. **Images de badge** (`/sw/…/qr.png`, `/sw/…/br.png`) : elles exigent désormais une connexion (titulaire du badge ou gestionnaire).


## Textes personnalisés (mails, alertes, message de ré-adhésion)

Les mails aux membres, les modèles d'emails et certains contenus dynamiques peuvent contenir des balises Twig, comme `{{ beneficiary.firstname }}`. En 2.0, ces textes n'utilisent que ce qui figure dans une liste fermée :

| | Disponible |
|---|---|
| Balises | `if`, `for`, `set`, `apply`, `spaceless` |
| Membre (`beneficiary`) | nom, prénom, email, téléphone, adresse, numéro de membre, adhésions, créneaux, commissions, formations |
| Alertes de créneaux (`alerts`, `date`) et de retard (`membership_late_alerts`) | tout ce qu'utilisent les textes par défaut |
| Message de ré-adhésion | `remainingDays`, `expirationDate` |
| Réglages | nom et adresse du site, mail de contact, monnaie locale, durée du cycle et de l'adhésion |
| Filtres et fonctions | ceux de Twig pour le texte, les nombres, les dates et les listes ; les dates en français (`date_fr_long`…), `duration_from_minutes`, `expire`, `markdown` ; `path`, `url`, `asset` |

La liste exacte se trouve en tête de `src/Twig/EditableText.php`. S'il manque à votre coopérative une information utile, ouvrez une issue.

**Avant la mise en production**, sur une instance de test :

1. Ouvrez les pages « Contenus dynamiques » et « Modèles d'emails » de l'administration : les textes à corriger y sont signalés, avec la raison. Le même message s'affiche à l'enregistrement d'un texte.
2. Essayez chaque texte personnalisé, car certaines informations ne sont contrôlées qu'à l'envoi :
    - **Mails aux membres** : envoyez-vous un mail avec chaque modèle.
    - **Alertes de créneaux** : `php bin/console app:shift:send_alerts AAAA-MM-JJ 1,2 --emails=vous@example.org`, pour un jour où il manque du monde (`1,2` : identifiants des postes). Pour Mattermost, remplacez `--emails=…` par l'adresse d'un webhook de test : `--mattermostUrl=https://mattermost.example.org/hooks/…`.
    - **Alertes de retard** : `php bin/console app:shift:send_late_shifters --emails=vous@example.org`. Il faut au moins un membre en retard, sinon rien n'est envoyé.
    - **Rappel de créneau** : `php bin/console app:shift:reminder AAAA-MM-JJ`. Attention, cette commande écrit aux membres inscrits ce jour-là : ne la lancez que si l'instance de test n'envoie pas de vrais mails.
    - **Message de ré-adhésion** : ouvrez la page d'accueil avec le compte d'un membre dont l'adhésion expire bientôt.

    Si vos tâches planifiées utilisent `--emailTemplate` ou `--mattermostTemplate`, reprenez la même option.
3. Vérifiez que c'est bien votre texte qui s'affiche, et non le texte par défaut.

Tant qu'un texte n'est pas corrigé :

- le mail aux membres n'est envoyé à personne, et le texte reste à l'écran pour être corrigé ;
- les alertes de créneaux et de retard, et le message de ré-adhésion, utilisent le texte par défaut. Celui des alertes de retard contient le nom, le numéro et le compteur de chaque membre en retard : vérifiez qui reçoit ces alertes ;
- le rappel de créneau part sans le texte de la coopérative.

Pour les envois automatiques, la raison est aussi écrite dans le journal de l'application.


## Point d'entrée de l'application (nginx)

Le point d'entrée PHP a changé dans Symfony 4. La configuration nginx doit être mise à jour en conséquence :

| Version           | Point d'entrée     |
|-------------------|--------------------|
| 1.x (Symfony 3.4) | `web/app.php`      |
| 2.0 (Symfony 4.4) | `public/index.php` |

Penser à mettre à jour le `root` et le `fastcgi_param SCRIPT_FILENAME` dans la configuration nginx.

La modification du fichier de configuration nginx pourra donc ressembler à ceci :

```diff
-    root   /elefan/web/;
+    root   /elefan/public/;

    location / {
-        index  app.php;
+        index  index.php;
-        try_files $uri /app.php$is_args$args;
+        try_files $uri /index.php$is_args$args;
    }
```

Si votre configuration contient la règle des images de badge (`/sw/…/qr.png`, `/sw/…/br.png`), remplacez-y aussi `/app.php` par `/index.php` (voir le [guide d'installation sur serveur](install.serveur.md#nginx)).


## Fichiers envoyés (logos de services, images d'événements)

En 1.x, les fichiers envoyés étaient stockés dans `web/uploads/`. Le dossier `web/` n'étant plus servi en 2.0, ils sont désormais stockés dans `public/uploads/`.

Copiez les fichiers existants de l'ancienne installation vers la nouvelle (adaptez les chemins) :

```shell
cp -a /var/www/gestion-compte/web/uploads /var/www/gestion-compte-sf4/public/
```

Le dossier `public/uploads/` doit être accessible en écriture par l'utilisateur PHP. Sans cette copie, les logos de services et les images d'événements déjà envoyés ne s'affichent plus.


## Commande `app:code:update_igloohome`

La commande utilise désormais la nouvelle API Igloohome (identifiants OAuth) au lieu de la clé d'API partenaire. Ses arguments `api_key` et `lock_id` sont supprimés ; restent `start`, `end` et les destinataires des alertes.

1. Renseignez dans `.env` les variables `IGLOOHOME_CLIENT_ID`, `IGLOOHOME_CLIENT_SECRET`, `IGLOOHOME_API_AUTH_URL` et `IGLOOHOME_API_DEVICE` (voir `.env.dist`).
2. Mettez à jour votre crontab :

```diff
- php bin/console app:code:update_igloohome <api_key> <lock_id> <start> <end> <destinataires>
+ php bin/console app:code:update_igloohome <start> <end> <destinataires>
```

## Stratégie de migration recommandée

Les versions 1.47 et 2.0 partagent le même schéma de base de données, ce qui permet de revenir en 1.47 sans manipulation
de BDD si nécessaire.

Il est donc recommandé de procéder ainsi :

1. Installer la version 2.0 dans un répertoire séparé (par exemple `/var/www/gestion-compte-sf4`).
2. Configurer le fichier `.env` de cette nouvelle installation. Suivre
   les [instructions d'installation](./install.serveur.md#installation) **sans utiliser les commandes qui modifient la base de
   données**
3. Créer une nouvelle configuration nginx pointant vers ce répertoire.
4. Changer le lien symbolique dans `/etc/nginx/sites-enabled` pour pointer sur la nouvelle configuration

```shell
sudo ln -sf /etc/nginx/sites-available/membres-sf4 /etc/nginx/sites-enabled/membres
sudo systemctl reload nginx
```

Cette approche permet de basculer (et revenir en arrière) sans interruption de service.

⚠️ Si vous voulez garder la possibilité de revenir en 1.47, ne lancez pas `php bin/console doctrine:migrations:migrate`. La 2.0 ne contient aucune nouvelle migration, mais elle utilise doctrine/migrations 3 : sa première exécution convertit la table `migration_versions` dans un format que la 1.47 ne reconnaît plus (elle croirait alors qu'aucune migration n'a été appliquée).
