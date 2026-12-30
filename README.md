# Espace adhérent super marché coopératifs

Application symfony pour la gestion d'une épicerie ou d'un super marché coopératif.

Ce code est à l'initiative de [l'éléfan](https://lelefan.org/), projet grenoblois de super marché coopératif.<br />
Il est open source, sous licence GPLv3.

Cet outil est utilisé par plus d'une dizaine d'autres coopératives en France.

## Captures d'écran

_cliquez pour voir l'image en grand_

|Page|Image|
|---|---|
|Page d'accueil (anonyme)|![home_anon](doc/images/20221105_homepage_anon.png)|
|Page d'accueil (membre)|![home](doc/images/20221105_homepage_raphael.png)|
|Membre : s'inscrire à un créneau|![shifts](doc/images/20230917_shifts.png)|
|Membre : gérer son compte|![account](doc/images/20230917_account.png)|
|Page d'administration|![admin](doc/images/20230917_homepage_admin.png)|
|Administration : gestion de la semaine type|![admin_shifts](doc/images/20230917_admin_shifts.png)|
|Administration : gestion des créneaux|![admin_period](doc/images/20230917_admin_period.png)|
|Administration : gestion des membres|![admin_member](doc/images/20230917_admin_member.png)|

## Projet

* [Liste des Issues](https://github.com/elefan-grenoble/gestion-compte/issues) (n'hésitez pas à en créer une pour lancer la discussion !)
* [Board Kanban](https://github.com/elefan-grenoble/gestion-compte/projects/5)

## Installation

* [Guide d'installation local](doc/install.local.md)
* [Guide d'installation sur serveur avec Docker](doc/install.serveur.docker.md) (recommandé) et [migration depuis une installation sans Docker](doc/migration.baremetal-docker.md)
* [Guide d'installation sur serveur sans Docker](doc/install.serveur.md)
* [Guide de mise à jour](doc/maj.md)
* [Guide de mise en route](doc/start.md)

## Developpement

* Stack technique :
  * PHP 7.4
  * Symfony 3.4
  * jQuery 3.6
  * Materialize 1.2.2
  * MySQL/MariaDB

[Guide du développeur](doc/dev.md)
[Lancer les tests en local sous docker (ISO CI)](doc/install.tests.linux.md)
[Guide de la suite de tests (architecture, helpers, règles d'écriture, CI)](doc/tests.md)
[Export anonymisé de la base](doc/anonymized-export.md)
[Connecter un outil à l'espace membre (OAuth2)](doc/oauth.md)

## Liste des fonctionnalités

Voir la documentation sur le [wiki](https://github.com/elefan-grenoble/gestion-compte/wiki)
