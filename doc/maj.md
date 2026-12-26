# Mettre à jour l'application

## A lire avant de mettre à jour

Il y a peut-être eu des modifications importantes entre votre version actuelle, et la nouvelle que vous vous apprêtez à installer. Prenez-en connaissance avant :)

* lire le Changelog : https://github.com/elefan-grenoble/gestion-compte/releases
* lire la section plus bas "Rétro-compatibilité et nouveautés"

## Etape 1 : Récupérer le code

### Vous avez installé avec git

1. Déplacement à la racine du projet

```shell
cd /var/www/html/gestion-compte
```

2. Récupérer la dernière version

```shell
git fetch
git checkout vX.Y.Z
```

### vous n'avez pas installé avec git (ex via ftp)

1. Téléchargez la dernière version de l'application via https://github.com/elefan-grenoble (releases, ou main)
2. Déplacez l'intégralité du code téléchargé sur votre serveur afin d'écraser les anciens fichiers
3. Connectez-vous en ligne de commande sur votre serveur et déplacez vous dans le dossier

```shell
cd /var/www/html/gestion-compte
```

## Etape 2 : Finaliser la mise à jour

1. Exécution de l'installation des dépendances

```shell
composer install
```

2. Mise à jour de la base de données

```shell
php bin/console doctrine:migrations:migrate
```

3. Construire les fichiers JavaScript et CSS (Webpack Encore, nécessite Node.js)

```shell
npm ci
npm run build
```

4. Vider le cache de production

```shell
php bin/console cache:clear --env=prod
```

**Voilà ! Votre application est maintenant à jour**

## Rétro-compatibilité et nouveautés

### Décembre 2026 : l'extension PHP `intl` devient obligatoire

Les dates en français sont maintenant écrites avec l'extension PHP `intl`, déclarée dans `composer.json`. **Sans elle, `composer install` s'arrête en erreur** (`ext-intl is missing from your system`) : installez-la avant de mettre à jour.

Pour savoir si elle est déjà là (la commande n'affiche rien quand elle manque) :

```shell
php -m | grep intl
```

Pour l'installer sur Debian ou Ubuntu, avec la version de PHP du serveur, puis relancer PHP :

```shell
sudo apt install php7.4-intl
sudo systemctl restart php7.4-fpm
```

Vérifiez aussi le PHP qui sert le site, qui peut être différent de celui de la ligne de commande. Sur un hébergement mutualisé, l'extension s'active dans l'interface de l'hébergeur.

Avec l'installation Docker, rien à faire : l'image contient déjà l'extension.

### Décembre 2026 : envoi des mails en arrière-plan

Pour ne plus faire attendre le navigateur lors d'un envoi à beaucoup de membres, les mails écrits depuis la page d'envoi peuvent partir en arrière-plan (migration à jouer). Il suffit d'ajouter une ligne au crontab du serveur (voir [install.serveur.md](install.serveur.md#crontab)) :

```
* * * * * php /chemin/vers/le/projet/bin/console app:mail:send-pending
```

Avec l'installation Docker, rien à faire : la ligne est déjà dans `.docker/prod/crontab`.

Tant que cette ligne n'est pas en place, rien ne change : les mails partent pendant la requête comme avant. `MAIL_QUEUE_ENABLED=0` dans le `.env` désactive l'envoi en arrière-plan même avec la ligne.

### Novembre 2026 : historique des mails

Tous les mails envoyés par l'application sont maintenant enregistrés (table `email_log`, migration à jouer) et visibles dans **Administration > Mails > Historique**. Seul le contenu des mails écrits par un administrateur est conservé.

**Si votre `.env` vient d'un ancien `.env.dist`**, vérifiez que `DATABASE_URL` finit par `&charset=utf8mb4` (et non `&charset=utf8`). Le paramètre de l'URL l'emporte sur `doctrine.yaml` : avec `utf8`, un mail dont le sujet ou le corps contient un emoji n'est pas enregistré dans l'historique (le mail part quand même).

### Mars 2026

[Documentation pour mise à jour de la version 1.47.2 à la version 2.0](maj-v2.0.md)

### Novembre 2022 : nouveau champ Beneficiary.created_at

La [release v1.37.6](https://github.com/elefan-grenoble/gestion-compte/releases/tag/v1.37.6) a rajouté la date de création au `Beneficiary`. Elle se rempli à chaque nouvelle création, mais vous pourriez avoir envie de remplir le champ pour les bénéficiaires existants. Des scripts sont disponibles dans la [PR correspondante](https://github.com/elefan-grenoble/gestion-compte/pull/604).

### Novembre 2022 : nouveau champ Membership.created_at

La [release v1.37.6](https://github.com/elefan-grenoble/gestion-compte/releases/tag/v1.37.6) a rajouté la date de création au `Membership`. Elle se rempli à chaque nouvelle création, mais vous pourriez avoir envie de remplir le champ pour les membres existants. Des scripts sont disponibles dans la [PR correspondante](https://github.com/elefan-grenoble/gestion-compte/pull/605).

### Novembre 2021 : la table PeriodPosition est vidée

Un [commit en Novembre 2021](https://github.com/elefan-grenoble/gestion-compte/commit/f074ada813a7f3475db63b2ff2b21d8c9d2faff9) a supprimé la table `PeriodPosition`. Cela correspond au différents postes types dans la semaine type. Il faut donc que les coops la recréé

Impact
* chaque `Shift` stock au moment de sa génération l'information de sa position correspondante. Ce lien a donc disparu. Cela a un impact direct sur la fonctionnalité de "pré-reservation de créneau"
* certaines de vos stats peuvent en patir

Solution
* La coop garde un backup de sa semaine type
* Une fois la migration effectuée, elle recrée sa semaine type
* Une commande `FixShiftMissingPositionCommand` a été rajoutée dans la [release v1.45.6](https://github.com/elefan-grenoble/gestion-compte/releases/tag/v1.45.6) pour ensuite re-lier les `Shift` à leur `PeriodPosition`. Son usage est documenté dans la [PR correspondante](https://github.com/elefan-grenoble/gestion-compte/pull/1055).
