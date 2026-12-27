# Installation sur un serveur

> Pour une nouvelle installation, préférer l'[installation avec Docker](install.serveur.docker.md) : images prêtes à l'emploi, PHP corrigé, HTTPS automatique. Une installation existante peut y [migrer](migration.baremetal-docker.md). Cette page décrit l'installation sans Docker (PHP, nginx et MySQL sur le serveur, mises à jour avec `dploy.sh`).

## Prérequis

* PHP 8.3, à jour des correctifs de sécurité (voir [Sécurité PHP](#sécurité-php-cve-2026-109618--cve-2026-109619)) ; `composer install` refuse une version plus ancienne
* Node.js (construction des fichiers JavaScript et CSS)
* [Composer](https://getcomposer.org/)
* Mysql (ou mariadb)
* php-mysql (ou php-pdo_mysql)
* php-xml
* php-gd
* php-intl (dates en français)

## Installation

Clone code

```shell
git clone https://github.com/elefan-grenoble/gestion-compte.git
cd gestion-compte
```

Lancer la configuration

```shell
composer install
```

Creer la base de donnée

```shell
php bin/console doctrine:database:create
```

Migrer : creation du schema

```shell
php bin/console doctrine:migrations:migrate
```

Construire les fichiers JavaScript et CSS (Webpack Encore)

```shell
npm ci
npm run build
```

Lancer le serveur (si pas de serveur web)

```shell
php bin/console server:start
```

Attention, par défaut ce serveur n'est pas accessible depuis l'extérieur vu qu'il écoute en local seulement (127.0.0.1).
Pour le rendre accessible, il faut utiliser la commande suivante :

```shell
php bin/console server:start *:8080
```

Pour un usage en production, il est très fortement recommandé d'utiliser un vrai serveur Web tel que Apache ou Nginx.

Ajouter `127.0.0.1 membres.yourcoop.local` au fichier _/etc/hosts_.

Créer l'utilisateur super admin en ligne de commande : `php bin/console app:user:install_super_admin` (identifiants : `SUPER_ADMIN_USERNAME` / `SUPER_ADMIN_INITIAL_PASSWORD`, à changer à la première connexion). La page `/user/install_admin` ne crée plus le super admin d'une instance neuve.

## En prod

### nginx

Avec nginx, ligne necessaire pour avoir les images dynamiques de qr et barecode (au lieu de 404)

```
location ~* ^/sw/(.*)/(qr|br)\.png$ {
	rewrite ^/sw/(.*)/(qr|br)\.png$ /index.php/sw/$1/$2.png last;
}
```

Les fichiers envoyés (logos de services, images d'événements) sont stockés dans `public/uploads/` et ne doivent jamais être exécutés. `public/uploads/.htaccess` le garantit avec Apache ; avec nginx, ajouter :

```
location ^~ /uploads/ {
	location ~* \.(php\d?|phtml|phar|pht)$ { return 403; }
}
```

Le `server` de l'application ne doit répondre qu'à son domaine (`server_name membres.macoop.fr;`). S'il est le serveur par défaut de son port (le seul, ou le premier déclaré), nginx lui transmet aussi les requêtes adressées à n'importe quel autre nom. L'application les refuse (`400`) quand `TRUSTED_HOSTS` est réglé dans `.env`, ou quand le nom est mal formé. Pour qu'elles n'atteignent même pas PHP, ajouter un `server` par défaut qui ferme la connexion, en suivant les précautions de [Derrière un proxy existant](install.serveur.docker.md#derrière-un-proxy-existant) (guide Docker, mais la configuration nginx est la même).

### Sécurité PHP (CVE-2026-109618 / CVE-2026-109619)

Ces deux failles permettent une exécution de code à distance sans authentification, avant même que l'application ne s'exécute. PHP 8.3 est corrigé à partir de la version 8.3.36.

* **Docker** : les images publiées contiennent un PHP corrigé, et leur construction refuse une version plus ancienne. Rien à faire.
* **Serveur sans Docker** : installer les mises à jour de sécurité de PHP, puis redémarrer php-fpm. Seule cette mise à jour protège complètement.
  * **Ubuntu 24.04** : le paquet `php8.3` est corrigé à partir de `8.3.6-0ubuntu0.24.04.13`. Le numéro reste 8.3.6 parce qu'Ubuntu ajoute les correctifs à la version d'origine : vérifier la version du paquet avec `dpkg -s php8.3-fpm | grep Version`, pas avec `php -v`.
  * **Debian** : aucune version stable ne fournit PHP 8.3 (Debian 12 a la 8.2, Debian 13 la 8.4). Utiliser le dépôt [deb.sury.org](https://deb.sury.org/), ou l'[installation avec Docker](install.serveur.docker.md). `composer install` accepte aussi PHP 8.4, mais Symfony 4.4 y remplit les journaux de messages de dépréciation, et seule la 8.3 est testée par la CI.

Durcissement recommandé dans tous les cas, à mettre dans le pool php-fpm (et non dans un `.user.ini` ni via `ini_set()`, appliqués trop tard). Redémarrer ensuite php-fpm : un simple `reload` ne suffit pas.

```ini
php_admin_flag[session.upload_progress.enabled] = off
php_admin_value[post_max_size] = 32M
php_admin_value[upload_max_filesize] = 24M
php_admin_value[max_file_uploads] = 5
php_admin_value[max_input_nesting_level] = 16
```

Côté nginx, limiter la taille des requêtes en cohérence avec `post_max_size`, et ne transmettre à PHP que le contrôleur frontal :

```nginx
client_max_body_size 32m;

location ~ ^/index\.php(/|$) {
    # fastcgi_pass … ;
    internal;
}
location ~ \.php$ { return 404; }
```

Tant que PHP n'est pas corrigé, l'avis de sécurité recommande aussi `php_admin_value[memory_limit] = -1` (accompagné d'une limite mémoire cgroup sur le service) et `pm.max_requests = 1`. Ne jamais limiter php-fpm avec `RLIMIT_AS`/`RLIMIT_DATA` (`LimitAS=` systemd, `ulimit -v`).

Références : [GHSA-w8hw-w9fx-j79w](https://github.com/php/php-src/security/advisories/GHSA-w8hw-w9fx-j79w), [GHSA-6wmf-4rv5-p3rp](https://github.com/php/php-src/security/advisories/GHSA-6wmf-4rv5-p3rp).

### crontab

```
# generate shifts in 27 days (same weekday as yesterday)
55 5 * * * php YOUR_INSTALL_DIR_ABSOLUTE_PATH/bin/console app:shift:generate $(date -d "+27 days" +\%Y-\%m-\%d)

# free pre-booked shifts
55 5 * * * php YOUR_INSTALL_DIR_ABSOLUTE_PATH/bin/console app:shift:free $(date -d "+21 days" +\%Y-\%m-\%d)

# send reminder 2 days before shift
0 6 * * * php YOUR_INSTALL_DIR_ABSOLUTE_PATH/bin/console app:shift:reminder $(date -d "+2 days" +\%Y-\%m-\%d)

# execute routine for cycle_end/cycle_start, everyday
5 6 * * * php YOUR_INSTALL_DIR_ABSOLUTE_PATH/bin/console app:user:cycle_start

# send alert on shifts booking (low)
0 10 * * * php YOUR_INSTALL_DIR_ABSOLUTE_PATH/bin/console app:shift:send_alerts $(date -d "+2 days" +\%Y-\%m-\%d) 1

# send a reminder mail to the user who generate the last code but did not validate the change.
45 21 * * * php YOUR_INSTALL_DIR_ABSOLUTE_PATH/bin/console app:code:verify_change --last_run 24

# send the mails written by an admin in the background (page "Envoyer un mail")
# until this line runs, those mails are sent during the request, as before
* * * * * php YOUR_INSTALL_DIR_ABSOLUTE_PATH/bin/console app:mail:send-pending
```

## Mise en route

* Suivez le [guide de mise en route](start.md)
