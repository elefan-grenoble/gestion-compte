# Changelog

## [2.0.0](https://github.com/elefan-grenoble/gestion-compte/compare/v1.47.2...v2.0.0) (2027-01-02)


### ⚠ BREAKING CHANGES

* **deploy:** /api n'accepte plus le cookie de session (jeton Bearer seul) ; le super admin d'une nouvelle installation se crée par app:user:install_super_admin ; l'ajout et le retrait de rôle passent en POST ; les images de badge exigent une connexion. Actions avant la mise en production (recette OAuth, .env, règle nginx pour /uploads/) détaillées dans doc/maj-v2.0.md.
* changement des arguments de la commande app:code:update_igloohome

### Nouveautés

* **adhesion:** adresse postale facultative pour adhérer ([#1326](https://github.com/elefan-grenoble/gestion-compte/issues/1326)) ([fa9caa8](https://github.com/elefan-grenoble/gestion-compte/commit/fa9caa8033d70ba3d5d420a919184cf56905ef84))
* **adhesion:** téléphone obligatoire à l'inscription ([#1327](https://github.com/elefan-grenoble/gestion-compte/issues/1327)) ([364a9ce](https://github.com/elefan-grenoble/gestion-compte/commit/364a9ce2450b627daeeadf8fd81ca91a4d5b81f2))
* **anonymization:** export de base de données anonymisée auto-vérifié ([#1257](https://github.com/elefan-grenoble/gestion-compte/issues/1257)) ([6b768fc](https://github.com/elefan-grenoble/gestion-compte/commit/6b768fc3fceecec8f8adf9d350754ecc33415a5e))
* **badgeuse:** fenêtre de badgeage anticipé configurable ([#1329](https://github.com/elefan-grenoble/gestion-compte/issues/1329)) ([4d8ac30](https://github.com/elefan-grenoble/gestion-compte/commit/4d8ac304edd2a0d55d479a412fa486059f83dc57))
* **beneficiary:** statut « nouveau » selon l'ancienneté et les créneaux faits ([df9158a](https://github.com/elefan-grenoble/gestion-compte/commit/df9158af7243dc68e434211ce1643277fc313a67))
* **boitier:** afficher le code du boîtier par groupes de 3 chiffres ([d9fee9f](https://github.com/elefan-grenoble/gestion-compte/commit/d9fee9fe7c602735cd5143e9cfcd987955ad2665))
* **booking:** ajouter une légende à la page admin des créneaux ([a400d05](https://github.com/elefan-grenoble/gestion-compte/commit/a400d05645a5a9062885fc8120ccf792913eb484))
* **code:** afficher le code du boîtier par groupes de 3 chiffres ([6ce4a0e](https://github.com/elefan-grenoble/gestion-compte/commit/6ce4a0eeaca183a9c0661956e8c36dc3fe72322f))
* **content:** rendre le message de réadhésion modifiable dans les contenus dynamiques ([6611f6a](https://github.com/elefan-grenoble/gestion-compte/commit/6611f6a8f83e916b91cbdd16cb7651529a379997))
* **contenu:** rendre le message de ré-adhésion modifiable dans les contenus dynamiques ([e904933](https://github.com/elefan-grenoble/gestion-compte/commit/e9049339002fdb249578e2ef9d57c5b7f44ad47d))
* Correctifs pour utiliser symfony4 ([0a860c0](https://github.com/elefan-grenoble/gestion-compte/commit/0a860c0ea06c064bddab6e9f3af55cce0791b8c9))
* **docker:** sauvegardes, réglages et journaux de la stack de production ([6925261](https://github.com/elefan-grenoble/gestion-compte/commit/692526163f57def301f3ccf096a2a15059b4fa99))
* **docker:** stack docker-compose de production ([76a6517](https://github.com/elefan-grenoble/gestion-compte/commit/76a65177351e5122906ade6a608e8e332f695c1c))
* **docker:** stack docker-compose de production et migration depuis une installation sans Docker ([eeb7a87](https://github.com/elefan-grenoble/gestion-compte/commit/eeb7a8719e922f615eba11a966acf37b1668ee73))
* **header:** peaufiner la logique du bandeau d'ouverture ([08625db](https://github.com/elefan-grenoble/gestion-compte/commit/08625dba04742749a5b0aead8e1387e9e3c31e8f))
* **horaires:** afficher le jour plutôt que la date sous 7 jours ([a4c4e49](https://github.com/elefan-grenoble/gestion-compte/commit/a4c4e494b4d121b7f6f76d7508917326feb196df))
* **horaires:** afficher le prochain changement après une flèche ([a3363e0](https://github.com/elefan-grenoble/gestion-compte/commit/a3363e0ea8e8cec3334884b0280665122d3830e0))
* **horaires:** bandeau ouvert/fermé plus sobre avec la prochaine ouverture ou fermeture ([7a455eb](https://github.com/elefan-grenoble/gestion-compte/commit/7a455eb6d0d7b0f8e85d24a5a540ffcd9dd409c9))
* **horaires:** statut du magasin selon le remplissage des créneaux (option) ([1d73bf2](https://github.com/elefan-grenoble/gestion-compte/commit/1d73bf24d8a051ada00ce45d269c326e4887f6ff))
* **login:** ajouter un bouton pour afficher le mot de passe ([#1346](https://github.com/elefan-grenoble/gestion-compte/issues/1346)) ([d86b80d](https://github.com/elefan-grenoble/gestion-compte/commit/d86b80d859998a27606670d8fc73fbb0271829a2))
* **logs:** Permettre d'envoyer les logs symfony vers stdout. ([86ec3b9](https://github.com/elefan-grenoble/gestion-compte/commit/86ec3b9f61dce8d0aa406067fea30705989aca0e))
* **mails:** envoi arriere plan (reprise) ([fce1611](https://github.com/elefan-grenoble/gestion-compte/commit/fce1611e5e0bbb3b6debde2fbf34686a8f4f3f82))
* **mails:** envoi en arrière-plan des mails écrits par un admin ([dfd6cea](https://github.com/elefan-grenoble/gestion-compte/commit/dfd6cea03ad1dd0e9cb1056d8a7a9d5d0d4cc30b))
* **mails:** historique des mails envoyés ([4fb2fa8](https://github.com/elefan-grenoble/gestion-compte/commit/4fb2fa8e69c8521307774b54ce72be83b1cfaaeb))
* **mails:** ne garder qu'un seul corps par envoi groupé ([0c3fff3](https://github.com/elefan-grenoble/gestion-compte/commit/0c3fff30136e6e92ec87364cbfd144d214d47b0a))
* **mails:** page d'historique des mails ([a9d9969](https://github.com/elefan-grenoble/gestion-compte/commit/a9d9969caffd4bce22090b553e35566d5bddb962))
* **oidc:** Passer la version de Keycloak en paramètre aux packages oauth, pour éviter les erreurs de communication entre Elefan et Keycloak. ([d81dd59](https://github.com/elefan-grenoble/gestion-compte/commit/d81dd595688758ea6aa3b6e6bab1f92aca4860d0))
* **remplacer SwiftMailer:** Configuration de Mailer. ([1413cfd](https://github.com/elefan-grenoble/gestion-compte/commit/1413cfd30239ab89649b577fe4662e41f4b5991b))
* **remplacer SwiftMailer:** Faire fonctionner l'envoi des mails 'mot de passe oublié' et de bienvenue. ([aa7150c](https://github.com/elefan-grenoble/gestion-compte/commit/aa7150c5cf42c953ea139300ea9053537eb3ca50))
* **remplacer SwiftMailer:** Installer Mailer. ([3d9e8b5](https://github.com/elefan-grenoble/gestion-compte/commit/3d9e8b59987dfc4199e193f68e048401b4c2faad))
* **remplacer SwiftMailer:** Remplacer tous les `Swift_Message` par des `Email`. ([8371285](https://github.com/elefan-grenoble/gestion-compte/commit/83712859f3cd086385a910476d98d15ba0caa6c9))
* **remplacer SwiftMailer:** Suppression des configurations SwiftMailer. ([11ebfff](https://github.com/elefan-grenoble/gestion-compte/commit/11ebfffb6341d6d79f0820a39f1e9cfff9d44d0a))
* **shift:** afficher le planning admin en pleine largeur, comme /schedule ([c8435b0](https://github.com/elefan-grenoble/gestion-compte/commit/c8435b0771c3a8ed3646164ca38125b43b773555))
* **shift:** afficher une pause quand aucun créneau n'existe dans la journée ([b924b1c](https://github.com/elefan-grenoble/gestion-compte/commit/b924b1c2c10a5b937d1a8b3a658b2724deba1db8))
* **shift:** afficher une pause quand aucun créneau n'existe dans la journée ([6fc2f19](https://github.com/elefan-grenoble/gestion-compte/commit/6fc2f195751eb94e9788c2c18b00f341e8f7a942))
* **shift:** aligner la popup et retirer le badge (q) des créneaux admin ([f1b8319](https://github.com/elefan-grenoble/gestion-compte/commit/f1b831907c125451cc60c2f1395cc7025ee3ab55))
* **shift:** calculer le placement des créneaux d'une journée en lignes ([aaedc3c](https://github.com/elefan-grenoble/gestion-compte/commit/aaedc3c78c6ec71e68e54dd9b76bb52ba553ff2d))
* **shift:** écrire le nom du type de créneau au-dessus des créneaux ([3ab3125](https://github.com/elefan-grenoble/gestion-compte/commit/3ab3125b5816d943cc60588dca88b0a070a8c0c5))
* **shift:** écrire le nom du type de créneau au-dessus des créneaux ([e3ded15](https://github.com/elefan-grenoble/gestion-compte/commit/e3ded15932fe0022d2971977f6ff30c586302637))
* **shift:** option --no-mail pour remplacer les créneaux sans prévenir par mail ([f86e0fe](https://github.com/elefan-grenoble/gestion-compte/commit/f86e0fe8b283319c5fe9bfbb68eedc38fb6865e4))
* **shift:** présenter les créneaux de manière plus compacte verticalement ([4a2bd86](https://github.com/elefan-grenoble/gestion-compte/commit/4a2bd8616d4c0039df5027c4ecba59eb40b9a29a))
* **shift:** proposer "Nouveau" dans le choix des formations d'un créneau (remplace [#1367](https://github.com/elefan-grenoble/gestion-compte/issues/1367)) ([2053c85](https://github.com/elefan-grenoble/gestion-compte/commit/2053c85732d2c4404a22876bf87e06d185f3d3af))
* **shift:** proposer « Nouveau ★ » dans le choix des formations d'un créneau ([13d72f4](https://github.com/elefan-grenoble/gestion-compte/commit/13d72f430f8365dedce043fd9cb5a6651e30e905))
* **shift:** ranger les créneaux sur des lignes compactes dans tous les plannings ([099e29b](https://github.com/elefan-grenoble/gestion-compte/commit/099e29b33905cd68f7553cd2e65e48e02cef3c89))
* **shift:** remplacer les créneaux déjà générés avec l'ancienne lettre ([a1133f6](https://github.com/elefan-grenoble/gestion-compte/commit/a1133f6571fcc4ec5e31596b4cb655cc6d8da9c4))
* **telephone:** afficher les numéros de téléphone par groupes de 2 chiffres ([#1328](https://github.com/elefan-grenoble/gestion-compte/issues/1328)) ([aeb05a0](https://github.com/elefan-grenoble/gestion-compte/commit/aeb05a0a7a2f30e600e3771b90c46b0b3532f83d))
* Un paramètre pour pouvoir désactiver la copie du mail de réservation de créneau ([#1196](https://github.com/elefan-grenoble/gestion-compte/issues/1196)) ([e466201](https://github.com/elefan-grenoble/gestion-compte/commit/e466201a8e9ed96c4242dad4ae4f3e3243c37885))
* utilisation de la nouvelle api igloohome ([#1168](https://github.com/elefan-grenoble/gestion-compte/issues/1168)) ([97b0a76](https://github.com/elefan-grenoble/gestion-compte/commit/97b0a764ec32a6ec69ef1b9b681a0395267c23e0))


### Corrections (bugs, typos...)

* **about:** afficher la version réelle de l'application ([#1409](https://github.com/elefan-grenoble/gestion-compte/issues/1409)) ([83399cf](https://github.com/elefan-grenoble/gestion-compte/commit/83399cff1dbdbf798ee3705cc25d62ace05108c6))
* **Adhésion rapide:** Bons champs sélectionnés en jQuery pour désactiver la saisie du montant si on passe par HelloAsso. ([53e5e36](https://github.com/elefan-grenoble/gestion-compte/commit/53e5e366cddda80d511cf16b8fb9e94c19ed5739))
* **adhesion:** corriger l'erreur 500 du bouton de relance ([#1324](https://github.com/elefan-grenoble/gestion-compte/issues/1324)) ([64a566f](https://github.com/elefan-grenoble/gestion-compte/commit/64a566fd8437ca63c8af4eff5ff926f8afcc34b4))
* Ajout d'une vieille version de twig pour le bundle gravatar. ([0babd04](https://github.com/elefan-grenoble/gestion-compte/commit/0babd043dd316b50379399452dafb9ba812ca6f0))
* **ajout membre commission:** Bug de l'autocomplete de materialize sans `<div class="input-field">` ([64f2ce7](https://github.com/elefan-grenoble/gestion-compte/commit/64f2ce727934d527dc5fee6acd603decd1bb0274))
* **badge:** exiger un jeton CSRF pour appairer, activer, désactiver ou supprimer un badge (I-SEC-6) ([416f9ee](https://github.com/elefan-grenoble/gestion-compte/commit/416f9ee5875c458d6ccc81e7d75e79d196c54642))
* **badge:** générer le QR code du badge avec l'API d'endroid/qr-code 4 (C-BUG-7) ([de2eeb9](https://github.com/elefan-grenoble/gestion-compte/commit/de2eeb9e0ed69f5cf7f24194e8f03ac8c24036bc))
* **badge:** poster le bénéficiaire depuis la modale de badge perdu (SWIPE-DISABLE-MODAL) ([36a07e3](https://github.com/elefan-grenoble/gestion-compte/commit/36a07e3477dd6d2bb376a259d3b82b9a7a98dac0))
* **badge:** restreindre les images de badge à leur titulaire et aux gestionnaires d'utilisateurs (I-SEC-9) ([f52f8ac](https://github.com/elefan-grenoble/gestion-compte/commit/f52f8ac116c9fc80e85a38ad1511d9c365eaab46))
* **beneficiary:** calculer l'ancienneté depuis la date de création ([2e459e7](https://github.com/elefan-grenoble/gestion-compte/commit/2e459e7d0e96d05fb9102f5f9dc920b208778e65))
* **beneficiary:** calculer l'ancienneté depuis la date de création ([71982a7](https://github.com/elefan-grenoble/gestion-compte/commit/71982a798f98653057c43264ecf42b04602bebe0))
* **beneficiary:** peaufiner la logique du statut "nouveau" (et la rendre paramétrable) ([ee04ee1](https://github.com/elefan-grenoble/gestion-compte/commit/ee04ee12c143c1543cc094d90e78ceb5304d8857))
* **booking:** filtrer le planning pendant la semaine 53 ([#1442](https://github.com/elefan-grenoble/gestion-compte/issues/1442)) ([25f51f5](https://github.com/elefan-grenoble/gestion-compte/commit/25f51f5439ad09829433c54f049215ed45a543cd))
* **booking:** supprimer le plus unaire parasite qui faisait planter la page pour les membres expirés (BOOKING-EXPIRED) ([5451249](https://github.com/elefan-grenoble/gestion-compte/commit/5451249bb7a4e20618a0f392a799fd32ba82bee4))
* Cannot check if an unsubmitted form is valid: Call Form::isSubmitted() before Form::isValid(). ([ee030fc](https://github.com/elefan-grenoble/gestion-compte/commit/ee030fca6d691d1848c47cc48698ee2284400e48))
* **ci:** diff-cover 9.2 prend --markdown-report ; asserter la réservation dans la spec de libération de créneau par l'admin ([0e9651c](https://github.com/elefan-grenoble/gestion-compte/commit/0e9651cfa1ab2ce4a960118241545499ba266757))
* **ci:** faire réellement bloquer le contrôle de couverture des lignes modifiées ([#1333](https://github.com/elefan-grenoble/gestion-compte/issues/1333)) ([e3e735e](https://github.com/elefan-grenoble/gestion-compte/commit/e3e735efc3177637765b41aeda70a15ce94ae46a))
* **ci:** réinstaller vendor/ quand composer.lock est plus récent que le cache ([da03ef2](https://github.com/elefan-grenoble/gestion-compte/commit/da03ef28046e7b46cf6ea33f5fea4d5b568c0c92))
* **command:** rejeter une date --to mal formée dans app:shift:generate (CLI-GENERATE-TO) ([aaf2c1f](https://github.com/elefan-grenoble/gestion-compte/commit/aaf2c1f155de72af88412adb23967524f6fa053c))
* **commission:** vérifier sans planter qui gère les membres d'une commission, lire la requête (I-SEC-5) ([9e6aef6](https://github.com/elefan-grenoble/gestion-compte/commit/9e6aef6bdd15b6a314fa4378ae9ce582c0daa234))
* Compatiblité de signature d'une classe de logging avec son interface mère. ([fff3e11](https://github.com/elefan-grenoble/gestion-compte/commit/fff3e112d8be57782c3073579cfe309b608918f8))
* **config:** fournir un mot de passe initial de super admin factice et le refuser (I-SEC-12) ([ad86dcc](https://github.com/elefan-grenoble/gestion-compte/commit/ad86dcc0dd8f8a37dfd2356273ebc3bad666408d))
* Configs de prod. ([f4b1474](https://github.com/elefan-grenoble/gestion-compte/commit/f4b14749f92c101b1b6e7f2b5ea0151db9327158))
* Configuration de la locale pour les dates en français. ([4648460](https://github.com/elefan-grenoble/gestion-compte/commit/4648460e8c607da5d63c5baf352adee444c30a98))
* **connexion:** ne pas réutiliser une page de connexion en cache avec un jeton CSRF expiré ([2ecd4df](https://github.com/elefan-grenoble/gestion-compte/commit/2ecd4df96b7e803dc3928a29c3ae6c6b62d4fa60))
* **connexion:** ne pas réutiliser une page de connexion en cache avec un jeton CSRF expiré ([edaeb29](https://github.com/elefan-grenoble/gestion-compte/commit/edaeb297205ed4c239adee21152a515b34f88d04))
* **connexion:** typer le retour de LoginPageCacheSubscriber::onKernelResponse ([22c0782](https://github.com/elefan-grenoble/gestion-compte/commit/22c07821b46d8bfd30fc7c7788af1b6addd5e9f3))
* correction d'erreurs remontées par phpstan ([#1169](https://github.com/elefan-grenoble/gestion-compte/issues/1169)) ([9da2122](https://github.com/elefan-grenoble/gestion-compte/commit/9da2122419ec7b18a75d3d1ba1b0cf7bdaf464ce))
* correction du namespace d'un fichier de migration ([b962e04](https://github.com/elefan-grenoble/gestion-compte/commit/b962e04ab1d9870f538fc5b66d86939351a53b7b))
* correction injection de dépendance dans les controller ([#1184](https://github.com/elefan-grenoble/gestion-compte/issues/1184)) ([b76327f](https://github.com/elefan-grenoble/gestion-compte/commit/b76327fb1586b53a6b40d449df53066ca813ead1))
* corriger les bugs épinglés par la suite de tests (22 correctifs) ([ee9a815](https://github.com/elefan-grenoble/gestion-compte/commit/ee9a8151a2c66c846c3ebf617604d326082b40db))
* **cycle:** flusher la bascule de gel en attente à la fin d'un cycle (CYCLE-FREEZE-FLUSH) ([c724c64](https://github.com/elefan-grenoble/gestion-compte/commit/c724c64033a18eb52492ae7228152b01b81913dd))
* **cycle:** sélectionner un seul mi-cycle par cycle pour une durée impaire (C-BUG-4) ([434b406](https://github.com/elefan-grenoble/gestion-compte/commit/434b406a9080d184376676c599bccf3863dfea74))
* **cycle:** suivre CYCLE_DURATION hors des cycles en semaines (C-BUG-4) ([9757618](https://github.com/elefan-grenoble/gestion-compte/commit/975761857b050a37d4bbe595e6b5d908d908c4e5))
* default-deny access_control terminal rule + api/oauth ordering ([#1256](https://github.com/elefan-grenoble/gestion-compte/issues/1256)) ([6626096](https://github.com/elefan-grenoble/gestion-compte/commit/66260967dcf6cc12039035e835a52e039b28c6e4))
* Déplacer le robots..txt dans le bon dossier web/ =&gt; public/. ([d3b952a](https://github.com/elefan-grenoble/gestion-compte/commit/d3b952a1e15ae81b7d4a92d1eab82e8c8c22aab5))
* **docker:** configuration php-fpm valide pour tout FPM_MAX_CHILDREN ([ebd6884](https://github.com/elefan-grenoble/gestion-compte/commit/ebd6884bdd6300b981e76ae9c3d2629a0bd62c93))
* **docker:** démarrer le conteneur cron après php ([09c517d](https://github.com/elefan-grenoble/gestion-compte/commit/09c517db7a98d5d185e29fcc05a3472d306ab6bd))
* **docker:** démarrer le conteneur cron après php ([c75feca](https://github.com/elefan-grenoble/gestion-compte/commit/c75feca381893f30725fd85251195f51cf5a272d))
* **docker:** PHP 7.4 corrigé contre CVE-2026-109618 / CVE-2026-109619 (urgent) ([#1301](https://github.com/elefan-grenoble/gestion-compte/issues/1301)) ([2f08d57](https://github.com/elefan-grenoble/gestion-compte/commit/2f08d57fe839ffd11f635da239dbbd2df010916e))
* **docker:** suites de revue de la stack de production ([f31ac64](https://github.com/elefan-grenoble/gestion-compte/commit/f31ac6470e6831f98de6d15832a7f105334f1ed7))
* **éditeur markdown:** Rendre SimpleMDE accessible partout (était auparavant chargé par `vanilla_top.js`). ([c4440e3](https://github.com/elefan-grenoble/gestion-compte/commit/c4440e308674ec5c1e0d6f5aa46f9cc09edf8464))
* **édition compte utilisateur:** Le chargement de template twig par chemin relatif le fonctionnait plus. ([6a08a9a](https://github.com/elefan-grenoble/gestion-compte/commit/6a08a9a0ab3313f38a4ce1dce8cb552fab87daf7))
* **EmailTemplate:** Renommage AppBundle =&gt; App. ([dd7e9d8](https://github.com/elefan-grenoble/gestion-compte/commit/dd7e9d823d85e52810619b638612cae9b498343e))
* Erreur dans le typage du booléen et de la chaîne de config pour le bouton gel de compte. ([48a35ee](https://github.com/elefan-grenoble/gestion-compte/commit/48a35ee1247cba19a6b19c235cb2074d052fbd29))
* erreurs phpstan, utilisation de l'injection de dépendance dans le constructeur pour une methode protected ([#1189](https://github.com/elefan-grenoble/gestion-compte/issues/1189)) ([d2fe688](https://github.com/elefan-grenoble/gestion-compte/commit/d2fe688b1814a3f57c8d262405c0380c9e0d1915))
* **event:** conserver dans ShiftBookedEvent le fait qu'une réservation vient d'un admin (I-BUG-5) ([3f1a0cc](https://github.com/elefan-grenoble/gestion-compte/commit/3f1a0cc6433b53041c6dbf1da6688bcff3479fe5))
* **event:** ignorer la suppression d'une procuration qui n'a pas encore de titulaire (I-BUG-1) ([64ac7df](https://github.com/elefan-grenoble/gestion-compte/commit/64ac7df04b7ad2bf3653f975ef664443594e5978))
* **event:** ignorer les procurations en attente de titulaire lors du filtrage par titulaire (I-BUG-2) ([dd61259](https://github.com/elefan-grenoble/gestion-compte/commit/dd61259c01ac837ab13f4f017203b02f53fbfa7c))
* **event:** refuser une procuration vers une adhésion sans inscription au lieu de planter (I-BUG-10) ([7e575ee](https://github.com/elefan-grenoble/gestion-compte/commit/7e575ee9a806a2a34edf04b1728e8372ed1a8211))
* **exemption:** proposer les dates des vrais cycles dans le calendrier ([#1410](https://github.com/elefan-grenoble/gestion-compte/issues/1410)) ([6a697d2](https://github.com/elefan-grenoble/gestion-compte/commit/6a697d29c11bf542a71dbf534fc8479edb4603ac))
* **fixtures:** garder le chargement des fixtures dans une seule transaction sous PHP 8 ([e762f80](https://github.com/elefan-grenoble/gestion-compte/commit/e762f8053f0a531f6e5726848f99c8819ba9b83f))
* forward-port du correctif de migration v1.31.3 (perte de données period_position) ([#1273](https://github.com/elefan-grenoble/gestion-compte/issues/1273)) ([9c58b38](https://github.com/elefan-grenoble/gestion-compte/commit/9c58b388c831fc5967a0f2167222f2767bd7eafd))
* génération du code barre de badge ([c277d01](https://github.com/elefan-grenoble/gestion-compte/commit/c277d01fa97462270f8802bccaa6eb55d71ebce3))
* **header:** restyliser le bandeau d'ouverture ([2d00b72](https://github.com/elefan-grenoble/gestion-compte/commit/2d00b72f8d02d2e703279f6df6b05ec96c7c9fa0))
* **helloasso:** ignorer les paiements hors formulaire d'adhésion dans le webhook ([#1318](https://github.com/elefan-grenoble/gestion-compte/issues/1318)) ([7938e36](https://github.com/elefan-grenoble/gestion-compte/commit/7938e36041eae27da0369c8756b855b562eee6c2))
* **helloasso:** n'accepter qu'un numéro de paiement comme identifiant de paiement notifié (I-SEC-7) ([ae9c050](https://github.com/elefan-grenoble/gestion-compte/commit/ae9c050b4e9445000e5d598e309d05030063e84b))
* **helloasso:** ne pas lier un paiement orphelin déjà lié (I-BUG-7) ([b84b50c](https://github.com/elefan-grenoble/gestion-compte/commit/b84b50ceb7017182971822cfe9f977b69c98782a))
* **helloasso:** rejeter un corps de notification qui n'est pas un objet JSON (I-BUG-8) ([705c1a3](https://github.com/elefan-grenoble/gestion-compte/commit/705c1a377c7462e9380b63dab45ffc9853763a8c))
* **helloasso:** répondre 503 aux notifications quand HelloAsso n'est pas configuré (m-BUG-1) ([9956e39](https://github.com/elefan-grenoble/gestion-compte/commit/9956e391979a01a671fe505a87f7ae491b6811b9))
* **horaires:** calculer open et next à partir des mêmes données ([b69ac4b](https://github.com/elefan-grenoble/gestion-compte/commit/b69ac4b1cb7958336f714d6490c57b6883d3ea8d))
* **horaires:** préciser le type de retour de getSlotsByDayOfWeek (PHPStan) ([51ea173](https://github.com/elefan-grenoble/gestion-compte/commit/51ea17348409827c2ce2ab02b58ccc9b114f59c2))
* **horaires:** préciser le type de retour de getStatusFromShifts (PHPStan) ([76f68a0](https://github.com/elefan-grenoble/gestion-compte/commit/76f68a0c277c6e22f38ba0e8e14b8c958ef9bc90))
* **horaires:** valeur par défaut de OPENING_HOUR_USE_SHIFTS_IN_OPEN_CLOSED_HEADER ([73b0528](https://github.com/elefan-grenoble/gestion-compte/commit/73b0528f0fcfd83628762adf19ec578389a12d9b))
* **horaires:** valeur par défaut pour OPENING_HOUR_USE_SHIFTS_IN_OPEN_CLOSED_HEADER ([8882ba1](https://github.com/elefan-grenoble/gestion-compte/commit/8882ba13ba1688caf644b403623570d32cab1c2b))
* **images:** Les images oubliées du passage à webpack. ([#1195](https://github.com/elefan-grenoble/gestion-compte/issues/1195)) ([987358a](https://github.com/elefan-grenoble/gestion-compte/commit/987358adad7bce8945d02f68d2a226057af16f5e))
* **javascript cookies:** `myCookieInit` et `Cookies` n'étaient plus accessibles. ([bff6cb1](https://github.com/elefan-grenoble/gestion-compte/commit/bff6cb1623015b1b00882216b2531f91e0f7c42a))
* **javascript:** La fonction `defer()` précédemment importée par `vanilla_top.js` n'est plus appelable. ([5fa7cee](https://github.com/elefan-grenoble/gestion-compte/commit/5fa7ceee5ded8669e00fdfb16378d33dcce30a30))
* **js:** exposer initCollapsible aux templates (JS-INIT-COLLAPSIBLE) ([609ade5](https://github.com/elefan-grenoble/gestion-compte/commit/609ade5835b1d827b1fc409ce9a475e9481f07b2))
* le paramètre secret n'est plus accessible. Création d'un paramètre dédié aux badges ([cf43083](https://github.com/elefan-grenoble/gestion-compte/commit/cf43083b1877e067c986f659c36a570730009578))
* **lecteur de carte:** la variable `barcode_submit_url` n'était plus définie. ([c940972](https://github.com/elefan-grenoble/gestion-compte/commit/c9409723faa58b6803d3c7910f84772cdb962c0f))
* Les dates d'exemptions de bénévolat ne sont pas libres. ([23f6bd1](https://github.com/elefan-grenoble/gestion-compte/commit/23f6bd1980e390075ea906a0495afe2ae9566304))
* Les paramètres de l'appli sont accessibles dans les contrôleurs via `$this->getParameter` (et plus `$this->container->getParameter`). ([6f05bdc](https://github.com/elefan-grenoble/gestion-compte/commit/6f05bdc39ad3cfd1183eed628d1bac62da95edb2))
* **log:** n'enregistrer aucune route pour les free logs créés hors d'une requête HTTP (I-BUG-9) ([f88bfa1](https://github.com/elefan-grenoble/gestion-compte/commit/f88bfa1981eb60621d142897209a0ac179bd57cc))
* lot de quick wins de l'audit sécu/qualité ([#1251](https://github.com/elefan-grenoble/gestion-compte/issues/1251), [#1252](https://github.com/elefan-grenoble/gestion-compte/issues/1252), [#1253](https://github.com/elefan-grenoble/gestion-compte/issues/1253), [#1255](https://github.com/elefan-grenoble/gestion-compte/issues/1255), [#1249](https://github.com/elefan-grenoble/gestion-compte/issues/1249)) ([#1276](https://github.com/elefan-grenoble/gestion-compte/issues/1276)) ([b0c7097](https://github.com/elefan-grenoble/gestion-compte/commit/b0c7097fc247c04578ba069f84a0f15e71de4fd9))
* **mail:** envoyer les emails sans leur partie dynamique quand elle est absente (I-BUG-4) ([09d2ec5](https://github.com/elefan-grenoble/gestion-compte/commit/09d2ec5ad693dac655da276630bb693b4dacecd5))
* **Mailer:** Cannot autowire argument $mailer: it references class "Symfony\Component\Mailer\Mailer" but no such service exists. Try changing the type-hint to "Symfony\Component\Mailer\MailerInterface" instead. ([69b1ae3](https://github.com/elefan-grenoble/gestion-compte/commit/69b1ae324a8dd2763f3f99b6de53152445657d12))
* **mails:** créer la table de l'historique en utf8mb4 ([66de6cd](https://github.com/elefan-grenoble/gestion-compte/commit/66de6cd8afe95977a1a62428d034983ef2b03adf))
* **mails:** faire marcher l'envoi en arrière-plan avec l'installation Docker ([f9d9187](https://github.com/elefan-grenoble/gestion-compte/commit/f9d9187c4f853a76b2287ace073ea8202dbc5d4b))
* **mails:** fiabiliser l'envoi en arrière-plan (relecture CodeRabbit) ([5e406d9](https://github.com/elefan-grenoble/gestion-compte/commit/5e406d9e0b6871621b342502a9e1daca9edaffb1))
* **mails:** ne plus décrire l'envoi en arrière-plan dans l'historique ([6e1d6b2](https://github.com/elefan-grenoble/gestion-compte/commit/6e1d6b2134b241ec08fa9d3d5af5a3fa8fbb4e54))
* **mails:** signaler les erreurs du filtre de l'historique ([b3a2787](https://github.com/elefan-grenoble/gestion-compte/commit/b3a278700877d326b3b9cc0f18387c36917ba1ad))
* **mails:** utiliser utf8mb4 pour la connexion à la base ([f541171](https://github.com/elefan-grenoble/gestion-compte/commit/f541171d46c27651d015add3af024a26f016ec95))
* **mail:** utiliser le helper SwipeCard injecté dans les listeners d'emailing (MAIL-SWIPECARD-DI) ([db05acb](https://github.com/elefan-grenoble/gestion-compte/commit/db05acb233c570e329c6c8b0446953f3e4faabab))
* **makefile:** build the test schema from the migrations ([#1260](https://github.com/elefan-grenoble/gestion-compte/issues/1260)) ([8f5e5f6](https://github.com/elefan-grenoble/gestion-compte/commit/8f5e5f6ecf5e525d30457cd74d61e8ddbd37bd99))
* **member:** refuser un code d'invitation mal formé au lieu de répondre 500 (I-BUG-12) ([b9419dc](https://github.com/elefan-grenoble/gestion-compte/commit/b9419dc47052156ebacf5df70a1ad39d255c3283))
* Ne pas autobind les paramètres helloasso pour l'instant. ([daab7f5](https://github.com/elefan-grenoble/gestion-compte/commit/daab7f5c00ffeb1cd3d75f71b6d7f4ac0f6fe207))
* ne plus supprimer les créneaux d'un bénéficiaire supprimé ([#1427](https://github.com/elefan-grenoble/gestion-compte/issues/1427)) ([db84a71](https://github.com/elefan-grenoble/gestion-compte/commit/db84a710f587faf7f6f9ae3c69a0aba36e971dcf))
* **nom des champs:** Supprimer l'option `block_prefix` pour éviter l'erreur "Unable to render the form because the block names array contains duplicates". ([6542a34](https://github.com/elefan-grenoble/gestion-compte/commit/6542a3471de769e305b34fbc9d8f8445877be36d))
* **php8:** remplacer strftime() et utf8_encode() dépréciés ([#1411](https://github.com/elefan-grenoble/gestion-compte/issues/1411)) ([30c9f31](https://github.com/elefan-grenoble/gestion-compte/commit/30c9f315f2c7e824238b510f0c5ee82d100b96d3))
* **phpstan:** suppression des fichiers inexistants dans la baseline ([0f4f48f](https://github.com/elefan-grenoble/gestion-compte/commit/0f4f48f9409f136749c989b1bfa74e657106a473))
* **phpstan:** typer le filtre to_code_groups ([63abe9f](https://github.com/elefan-grenoble/gestion-compte/commit/63abe9fc2a5bbe3c82e6321b11c100e6720ed213))
* Pour avoir des variables ===null dans l'appli, il faut leur rajouter `default::` ([#1197](https://github.com/elefan-grenoble/gestion-compte/issues/1197)) ([919b933](https://github.com/elefan-grenoble/gestion-compte/commit/919b9336f594c2475929340926aaeca9c61121d9))
* Rajout des paramètres `reserve_new_shift_to_prior_shifter` et `reserve_new_shift_to_prior_shifter_delay`. ([c89f202](https://github.com/elefan-grenoble/gestion-compte/commit/c89f20230fc66c2716df5c9ca40ace6050040e79))
* Récupérer la favicon elefan dans le nouveau dossier d'assets. ([c855970](https://github.com/elefan-grenoble/gestion-compte/commit/c855970bd7e03cefc540b9d2528832a73bc51205))
* réparation de la CI ([#1185](https://github.com/elefan-grenoble/gestion-compte/issues/1185)) ([2c5857f](https://github.com/elefan-grenoble/gestion-compte/commit/2c5857f454639ece0dc823ed3702f714eef332ae))
* **réservation de créneau:** Pouvoir déplier les quelques jours après la fin de cycle ([#1200](https://github.com/elefan-grenoble/gestion-compte/issues/1200)) ([9fca4cb](https://github.com/elefan-grenoble/gestion-compte/commit/9fca4cb698c161fbf5333591e25a42f638aa3af3))
* **security:** connexion badge appairage compte d'un autre ([#1424](https://github.com/elefan-grenoble/gestion-compte/issues/1424)) ([42fe119](https://github.com/elefan-grenoble/gestion-compte/commit/42fe119dd392910c53318b6e8e9e0d2089cfb600))
* **security:** corriger les failles épinglées par la suite de tests (11 correctifs) ([b739c1b](https://github.com/elefan-grenoble/gestion-compte/commit/b739c1b2d697a13adab965c657a8e0fb1572a825))
* **security:** encadrer les textes personnalisés, la recherche et le tri des membres ([#1439](https://github.com/elefan-grenoble/gestion-compte/issues/1439)) ([ac42238](https://github.com/elefan-grenoble/gestion-compte/commit/ac422389a763536ce6279315c55059eafda4680e))
* **security:** jeton d'édition fiches membre signé&lié à session ([#1425](https://github.com/elefan-grenoble/gestion-compte/issues/1425)) ([0fdf450](https://github.com/elefan-grenoble/gestion-compte/commit/0fdf450101a3c52468929549ffde91c7bb3de426))
* **security:** limiter la modification de l'e-mail d'un compte ([#1430](https://github.com/elefan-grenoble/gestion-compte/issues/1430)) ([229ca13](https://github.com/elefan-grenoble/gestion-compte/commit/229ca1379b19c1615c4410295717a683836e7fd4))
* **security:** placer les firewalls api et oauth_token avant main (I-SEC-14) ([3bbb85e](https://github.com/elefan-grenoble/gestion-compte/commit/3bbb85e15289bb96e6968721e7fdfc216dab38b6))
* **security:** post the admin list role removal as a form ([cc1a2f9](https://github.com/elefan-grenoble/gestion-compte/commit/cc1a2f9de6372e6d74b2e6b3d67a4291eb4dd497))
* **security:** retourner une redirection vers la page d'accueil quand aucun chemin cible n'est posté (I-BUG-6) ([d2e53fc](https://github.com/elefan-grenoble/gestion-compte/commit/d2e53fcd95e877e331ed31cc5009dc62194f67bc))
* **security:** un Host refusé ne fait plus tomber le worker PHP ([#1428](https://github.com/elefan-grenoble/gestion-compte/issues/1428)) ([8d1a756](https://github.com/elefan-grenoble/gestion-compte/commit/8d1a75682fe4299dc5955f3109ff2fbbc864cdc8))
* **session:** activer le "se souvenir de moi" et rendre la durée de session configurable ([#1332](https://github.com/elefan-grenoble/gestion-compte/issues/1332)) ([c060164](https://github.com/elefan-grenoble/gestion-compte/commit/c06016418962dfb575f3b1aa4c97e13ed18a727e))
* **shift:** afficher la gestion créneaux en pleine largeur, comme le planning ([3e6ca31](https://github.com/elefan-grenoble/gestion-compte/commit/3e6ca316aab0e197eefc47cf6a33516bc810a2c5))
* **shift:** afficher la raison pour laquelle un créneau ne peut pas être libéré (SHIFT-FREE-MESSAGE) ([c0bebcf](https://github.com/elefan-grenoble/gestion-compte/commit/c0bebcfb1fc159b595d1e1dac6b9870525011498))
* **shift:** clarifier la nomenclature des créneaux dans l'interface de gestion ([3de58f5](https://github.com/elefan-grenoble/gestion-compte/commit/3de58f5bae6383f70da26bd0ea707c04428f41dd))
* **shift:** concaténer le message d'épargne au lieu de l'additionner (SHIFT-FREE-SAVING-MESSAGE) ([8d906e5](https://github.com/elefan-grenoble/gestion-compte/commit/8d906e50ca3fd55a5352d88805a77c87ba8815f6))
* **shift:** envoyer le message aux co-participants au nom du membre connecté (SHIFT-CONTACT-FROM) ([3f2a85b](https://github.com/elefan-grenoble/gestion-compte/commit/3f2a85b6c02fa463b76ccfc074270d4f2d7ab26b))
* **shift:** garder le cycle A/B/C/D continu après une année à 53 semaine (urgent) ([1b6c3b1](https://github.com/elefan-grenoble/gestion-compte/commit/1b6c3b14a40772f3990bd1beb689cc16a55d096c))
* **shift:** garder le cycle A/B/C/D continu après une année à 53 semaines ([a776d88](https://github.com/elefan-grenoble/gestion-compte/commit/a776d88648f9702ce61aec52e22804eea510a0fb))
* **shift:** ne garder le cache des sommes de créneaux que pour la durée de la requête (SHIFT-QUOTA-CACHE) ([535a6e6](https://github.com/elefan-grenoble/gestion-compte/commit/535a6e6660f175fe3b31ed49956398f36232d2fe))
* **shift:** ne plus réattribuer un créneau « Nouveau » à qui ne l'est plus ([c3247f5](https://github.com/elefan-grenoble/gestion-compte/commit/c3247f549855ff46d9da3a8933f8eab5b1dd2cba))
* **shift:** refuser de libérer un créneau que personne ne détient au lieu de planter (SHIFT-FREE-FREE) ([ad13e30](https://github.com/elefan-grenoble/gestion-compte/commit/ad13e3022d56bc03ab735055e17db92d9c4c0688))
* **shift:** répondre 404 pour le formulaire de contact d'un créneau libre (SHIFT-CONTACT-FREE) ([437743e](https://github.com/elefan-grenoble/gestion-compte/commit/437743eec3413c5f3ab98e50a28be97728b80f48))
* **shift:** se rabattre sur la page de réservation admin quand aucun Referer n'est envoyé (SHIFT-NO-REFERER) ([e4ae118](https://github.com/elefan-grenoble/gestion-compte/commit/e4ae118d8810ea855911466d52f5a53090a1bf57))
* **shift:** tenir compte des créneaux déjà générés (relecture CodeRabbit) ([03ff0c9](https://github.com/elefan-grenoble/gestion-compte/commit/03ff0c99fc045c28e899a1307857258b43e697fc))
* Suppression du typage des commandes Helloasso et Igloohome ([#1281](https://github.com/elefan-grenoble/gestion-compte/issues/1281)) ([f1a1143](https://github.com/elefan-grenoble/gestion-compte/commit/f1a1143f59865b6a496d5fbbff70fb8af013acc2))
* **test:** calculer la date limite de app:member:close comme la commande ([#1335](https://github.com/elefan-grenoble/gestion-compte/issues/1335)) ([41b0259](https://github.com/elefan-grenoble/gestion-compte/commit/41b02594e0470af85a60d957ae58a6a97e47c1f5))
* **test:** marquer BOOKING-FOREIGN-CHOICE incomplet quand la page répond 500 ([0a882e8](https://github.com/elefan-grenoble/gestion-compte/commit/0a882e8727773949c2537b9ca5b018e5e944e5b6))
* **TimeLog:** Ajout de deux variables d'environnement manquantes. ([ce7ca5e](https://github.com/elefan-grenoble/gestion-compte/commit/ce7ca5ea99ba2dd32811e9921d0a53011fc5f4ac))
* **toasts:** Utiliser l'option `html:` au lieu de `text:` qui affiche un toast sans texte… ([787f778](https://github.com/elefan-grenoble/gestion-compte/commit/787f778fe99d5597a43ef5214a1c468bfa691fd3))
* **traduction:** passer la locale par défaut en français ([#1348](https://github.com/elefan-grenoble/gestion-compte/issues/1348)) ([53257d1](https://github.com/elefan-grenoble/gestion-compte/commit/53257d17936b06d4418ceb29937fb5db1192fcc8))
* **twig:** retourner aucune procuration reçue plutôt que null sans utilisateur (I-BUG-3) ([1e493b5](https://github.com/elefan-grenoble/gestion-compte/commit/1e493b57de5b2336d39cf9d0d4534f5d963c3704))
* **upload:** n'accepter que des images avec une extension d'image, ne jamais exécuter les uploads (C-SEC-3) ([5d973a9](https://github.com/elefan-grenoble/gestion-compte/commit/5d973a9ffd47d8120d8384272435bde1b17ae0da))
* **upload:** placer le .htaccess anti-exécution dans public/uploads/ (C-SEC-3) ([a502d73](https://github.com/elefan-grenoble/gestion-compte/commit/a502d73f70a234ac6a705f921c01ba04605186d7)), closes [#1247](https://github.com/elefan-grenoble/gestion-compte/issues/1247)
* **upload:** servir les fichiers envoyés depuis public/ et corriger le guide de mise à jour 2.0 ([#1302](https://github.com/elefan-grenoble/gestion-compte/issues/1302)) ([b17682e](https://github.com/elefan-grenoble/gestion-compte/commit/b17682eca1e82056dd2331f381dcfccf0a4aaedd))
* URLs dans les mails récurrents (cron) ([#1202](https://github.com/elefan-grenoble/gestion-compte/issues/1202)) ([93dbc49](https://github.com/elefan-grenoble/gestion-compte/commit/93dbc49119a3f63a1e9984ac6a585aa72dfe2dc3))
* **user:** changer les rôles par POST avec un jeton CSRF (I-SEC-10) ([e0b0eac](https://github.com/elefan-grenoble/gestion-compte/commit/e0b0eac29c41f1dcb6e0143ee25dd43cdfec1d3d))
* **user:** créer le super admin d'une installation neuve uniquement en ligne de commande (I-SEC-11) ([b8483ee](https://github.com/elefan-grenoble/gestion-compte/commit/b8483ee8122222efd7606cabc93499c096e9bd87))
* utilisation de l'injection de dépendance ([3600683](https://github.com/elefan-grenoble/gestion-compte/commit/3600683a778edf70fab53daef19348b039b340bf))
* utilisation de l'injection de dépendance, logger n'est pas dispo dans le container du controller ([3555a37](https://github.com/elefan-grenoble/gestion-compte/commit/3555a377fb57a3c71b43cb703e93e1c48cf51213))
* utilisation du server Symfony plutôt que le serveur de base php ([f229f7f](https://github.com/elefan-grenoble/gestion-compte/commit/f229f7ff1dab38d59e5ff0c873a819079dbb022e))


### Technique

* **`ContainerAwareCommand` déprécié:** Injecter les services et paramètres, autres commandes. ([b81ffdd](https://github.com/elefan-grenoble/gestion-compte/commit/b81ffdd82bf09769b76f027f7de5045cf604e0dd))
* **`ContainerAwareCommand` déprécié:** Injecter les services et paramètres, exemple de la `ShitGenerateCommand`. ([a128545](https://github.com/elefan-grenoble/gestion-compte/commit/a128545a2bfe88ec8ed0ee6b685029c739129199))
* abaisser le plancher du scan de traçabilité à mesure que les constats sont corrigés ([eafcbae](https://github.com/elefan-grenoble/gestion-compte/commit/eafcbaebbcdde1ac9473875c24eb06d8640d1522))
* Accélération de la page réservation de créneau ([#1191](https://github.com/elefan-grenoble/gestion-compte/issues/1191)) ([2dd592f](https://github.com/elefan-grenoble/gestion-compte/commit/2dd592f28e697be30c45149891976f3ed0ad5d8b))
* accepter une erreur 500 comme état ouvert de BOOKING-EXPIRED sous PHP 7.4 ([128906a](https://github.com/elefan-grenoble/gestion-compte/commit/128906ab373ebab2e199860b08a9cfa4701d8fc6))
* **adhesion:** renommer HIDE_ADDRESS_FIELD en DISPLAY_ADDRESS_FIELD ([#1343](https://github.com/elefan-grenoble/gestion-compte/issues/1343)) ([936ab1f](https://github.com/elefan-grenoble/gestion-compte/commit/936ab1f6d81f73502d74ef3d99dff8af11719aca))
* **admin:** couvrir les écrans d'administration avant PHP 8.3 ([#1432](https://github.com/elefan-grenoble/gestion-compte/issues/1432)) ([89710a1](https://github.com/elefan-grenoble/gestion-compte/commit/89710a1a75cc65d75760307bd96c605ffc13efe2))
* ajout d'une Github Action pour générer une liste des "top issues" ([#1114](https://github.com/elefan-grenoble/gestion-compte/issues/1114)) ([5225d82](https://github.com/elefan-grenoble/gestion-compte/commit/5225d822ae1510c912ea92d5f03e13059805e413))
* ajout de builders d'entités et d'un helper de connexion sans formulaire ([11ed2b6](https://github.com/elefan-grenoble/gestion-compte/commit/11ed2b6f77e26bdc227564076e7a211f92893911))
* ajout de helpers pour les tests de sécurité des routes, rôles et failles ouvertes ([03723fb](https://github.com/elefan-grenoble/gestion-compte/commit/03723fb14706e66c6bbfa4842467008f2822214b))
* appliquer le style de code aux tests du lot 3 et documenter les scénarios de réservation ([6105aac](https://github.com/elefan-grenoble/gestion-compte/commit/6105aacee8378dff5a6fb6faf78eb388ba38c61c))
* appliquer php-cs-fixer et élaguer la baseline phpstan pour les correctifs de sécurité ([5f1ad27](https://github.com/elefan-grenoble/gestion-compte/commit/5f1ad271713f6ad538cf6992b31755bab29a9c96))
* **badge:** rétablir le test de téléchargement du QR code (C-BUG-7) ([77b436f](https://github.com/elefan-grenoble/gestion-compte/commit/77b436f4f7888e42f9c8424c0e51378dd3895f15))
* bloquer sur la couverture des lignes modifiées, épingler les actions par SHA et ajouter des specs E2E ([226816f](https://github.com/elefan-grenoble/gestion-compte/commit/226816f8708dceca0fcdffb02c3840302c509aff))
* **booking:** clarifier la nomenclature de la page admin des créneaux ([391989c](https://github.com/elefan-grenoble/gestion-compte/commit/391989c390ae647fc8132709be5d505dcfe7c55b))
* **ci:** ajouter la configuration CodeRabbit ([#1353](https://github.com/elefan-grenoble/gestion-compte/issues/1353)) ([2636ac1](https://github.com/elefan-grenoble/gestion-compte/commit/2636ac113edaf6fa22e35200bf37680ecb7fade0))
* **commandes:** couvrir les commandes console et l'import CSV avant PHP 8.3 ([#1437](https://github.com/elefan-grenoble/gestion-compte/issues/1437)) ([d735131](https://github.com/elefan-grenoble/gestion-compte/commit/d735131469157c3d1e5a9bacd246fefcefb53d56))
* **commands:** couvrir app:beneficiary:randomise et app:doc ([a943321](https://github.com/elefan-grenoble/gestion-compte/commit/a943321f8911acf667e8b3e5071b9bc88680faa8))
* **commands:** couvrir app:member:close ([b718106](https://github.com/elefan-grenoble/gestion-compte/commit/b718106b55484b88c9642adcb7ef95b5411d584c))
* **commands:** couvrir app:shift:free ([c35dc32](https://github.com/elefan-grenoble/gestion-compte/commit/c35dc32b5bc7794a8c9e44eb66468416af9ad2c1))
* **commands:** couvrir app:shift:generate ([d779071](https://github.com/elefan-grenoble/gestion-compte/commit/d77907171665c0e56f54ec4ee3384af4b8a37761))
* **commands:** couvrir app:user:cycle_start ([243b621](https://github.com/elefan-grenoble/gestion-compte/commit/243b6211059c69caf1ad3abe8b81fe72e24cc1f4))
* **commands:** couvrir les commandes cron avec CommandTester ([442d847](https://github.com/elefan-grenoble/gestion-compte/commit/442d84778372680a3e3b5d8d8534bc89f6d14930))
* **connexion:** couvrir Keycloak, badges, HelloAsso et Igloohome avant PHP 8.3 ([#1434](https://github.com/elefan-grenoble/gestion-compte/issues/1434)) ([dfff1d7](https://github.com/elefan-grenoble/gestion-compte/commit/dfff1d75ffca3ef13f67b7c5b4e20a9233d2f274))
* construire les deux architectures depuis le commit déclencheur ([9c0ae16](https://github.com/elefan-grenoble/gestion-compte/commit/9c0ae16cdb92d7969b733f74e001ed18e2a6580f))
* construire, tester et publier les images de production sur ghcr.io ([4691404](https://github.com/elefan-grenoble/gestion-compte/commit/46914047cc4e29b6812ee3ef8f31e38c57c6a036))
* **contenu:** afficher le message de ré-adhésion dans le template ([a61ee0b](https://github.com/elefan-grenoble/gestion-compte/commit/a61ee0bf57acdedcf2213442be5f92995d282e15))
* couvrir l'acceptation, le refus et le contact des co-participants d'un créneau ([703f4cc](https://github.com/elefan-grenoble/gestion-compte/commit/703f4cc4fcad013454c7e59062532801a1e748d4))
* couvrir l'ajout, le détachement et le rattachement de bénéficiaires, et la vérification de procuration sans inscription ([6465152](https://github.com/elefan-grenoble/gestion-compte/commit/6465152ec1f32e952273b65b86db6fb624e6566c))
* couvrir l'enregistrement d'une réinscription ([18ed8d9](https://github.com/elefan-grenoble/gestion-compte/commit/18ed8d9a53b001ac9b4de8d797ca6a7ed387d9d3))
* couvrir la libération d'un créneau par son titulaire et par un gestionnaire de créneaux ([6968d6b](https://github.com/elefan-grenoble/gestion-compte/commit/6968d6bb382fda3272e8b763eb4445cbf57fcbf3))
* couvrir la réservation d'un créneau via l'endpoint JSON ([896bc0d](https://github.com/elefan-grenoble/gestion-compte/commit/896bc0d827aaefb91da9f76348448a08bed7e783))
* couvrir la réservation, la validation et la suppression de créneaux par l'admin ([11a04ee](https://github.com/elefan-grenoble/gestion-compte/commit/11a04ee3b0cd3951f3583ef15a91b833f72ff0d8))
* couvrir le côté membre des pages de réservation ([25b5ce9](https://github.com/elefan-grenoble/gestion-compte/commit/25b5ce99af0eca004ba8caa97ca690ecf536fc58))
* couvrir le gel, le retrait, l'envol et la suppression d'une adhésion ([c41b637](https://github.com/elefan-grenoble/gestion-compte/commit/c41b6379787e55a90e7820a98cd1c5991ce1e31c))
* couvrir les actions d'écriture de ShiftController, BookingController et MembershipController ([cf81975](https://github.com/elefan-grenoble/gestion-compte/commit/cf8197543c17822efae8804ce48c24541f735580))
* couvrir les listeners de time log et d'emailing et les services de free-log, de mailer et d'horaires ([82811ae](https://github.com/elefan-grenoble/gestion-compte/commit/82811aebc3c5fe6480b855f11575d2dc42b9365a))
* couvrir les listeners de time log et d'emailing et les services de free-log, de mailer et d'horaires d'ouverture ([b463c2f](https://github.com/elefan-grenoble/gestion-compte/commit/b463c2f75698a5dbbc06edb9d8f2095d217d4c23))
* couvrir les pages de réservation du back-office et les actions sur les buckets ([9b2e842](https://github.com/elefan-grenoble/gestion-compte/commit/9b2e842b38bb42bb5d83fba457a3ded7105dd5fb))
* couvrir les quick wins d'audit de b0c7097 ([a3cae08](https://github.com/elefan-grenoble/gestion-compte/commit/a3cae08a9f87355a38cb526d601dba35dba1b2b5))
* **creneaux:** couvrir les dates, les cycles et les compteurs avant PHP 8.3 ([#1435](https://github.com/elefan-grenoble/gestion-compte/issues/1435)) ([b9c9464](https://github.com/elefan-grenoble/gestion-compte/commit/b9c94645a2312fffba6cd1d0089f5665384cadad))
* déplacer le test de ShiftService à base de mocks vers la suite unitaire ([59b4fe6](https://github.com/elefan-grenoble/gestion-compte/commit/59b4fe67bbd8cf63d05da3200b5858dce40af1e5))
* **deps-dev:** bump @babel/core from 7.23.6 to 7.29.17 ([#1382](https://github.com/elefan-grenoble/gestion-compte/issues/1382)) ([249986f](https://github.com/elefan-grenoble/gestion-compte/commit/249986fafe808990e5e6b2389b17bec1e91e435c))
* **deps-dev:** bump browserslist from 4.22.2 to 4.28.8 ([#1278](https://github.com/elefan-grenoble/gestion-compte/issues/1278)) ([1a8851d](https://github.com/elefan-grenoble/gestion-compte/commit/1a8851d94cc2b0e43697ea5c5f394fc47e3c0b6c))
* **deps-dev:** bump compression from 1.7.4 to 1.8.2 ([#1288](https://github.com/elefan-grenoble/gestion-compte/issues/1288)) ([d5107c0](https://github.com/elefan-grenoble/gestion-compte/commit/d5107c0d888095857bf0d5002a934d95cb62933b))
* **deps-dev:** bump cross-spawn from 7.0.3 to 7.1.2 ([#1369](https://github.com/elefan-grenoble/gestion-compte/issues/1369)) ([0391ea9](https://github.com/elefan-grenoble/gestion-compte/commit/0391ea95279e82d7f126b106b575e992d8b79c49))
* **deps-dev:** bump launch-editor from 2.6.1 to 2.14.2 ([#1298](https://github.com/elefan-grenoble/gestion-compte/issues/1298)) ([40512d0](https://github.com/elefan-grenoble/gestion-compte/commit/40512d053314824a6a33dfd700cfeb307116d0a1))
* **deps-dev:** bump nanoid from 3.3.7 to 3.3.18 ([#1277](https://github.com/elefan-grenoble/gestion-compte/issues/1277)) ([6a79a61](https://github.com/elefan-grenoble/gestion-compte/commit/6a79a61944ebf96d37c59466d46dbe1a74a1aae1))
* **deps-dev:** bump node-forge from 1.3.1 to 1.4.3 ([#1336](https://github.com/elefan-grenoble/gestion-compte/issues/1336)) ([9b4dc77](https://github.com/elefan-grenoble/gestion-compte/commit/9b4dc77da76bd8d1c6d41339048c6fd882055de8))
* **deps-dev:** bump node-forge from 1.4.3 to 1.4.4 ([#1375](https://github.com/elefan-grenoble/gestion-compte/issues/1375)) ([4979670](https://github.com/elefan-grenoble/gestion-compte/commit/49796707ac382d2f7ae59da5d40eb26e79e8aa50))
* **deps-dev:** bump postcss-selector-parser from 6.0.13 to 6.1.6 ([#1339](https://github.com/elefan-grenoble/gestion-compte/issues/1339)) ([1e9e6ad](https://github.com/elefan-grenoble/gestion-compte/commit/1e9e6ad67f246df4df29213441be584318e1c638))
* **deps-dev:** bump proxy-addr from 2.0.7 to 2.0.8 ([#1290](https://github.com/elefan-grenoble/gestion-compte/issues/1290)) ([2dd027d](https://github.com/elefan-grenoble/gestion-compte/commit/2dd027df20338caac590f1f4854b018c47667605))
* **deps-dev:** bump source-map-js from 1.0.2 to 1.2.2 ([#1287](https://github.com/elefan-grenoble/gestion-compte/issues/1287)) ([6f5ab54](https://github.com/elefan-grenoble/gestion-compte/commit/6f5ab54856d63086cd7a485de9ffb20215f188d6))
* **deps-dev:** bump svgo from 2.8.0 to 2.8.4 ([#1280](https://github.com/elefan-grenoble/gestion-compte/issues/1280)) ([7465e5c](https://github.com/elefan-grenoble/gestion-compte/commit/7465e5cce3e5769fcf3d71ef43439b7ffa863bbc))
* **deps-dev:** bump terser from 5.26.0 to 5.51.4 ([#1372](https://github.com/elefan-grenoble/gestion-compte/issues/1372)) ([bab9daf](https://github.com/elefan-grenoble/gestion-compte/commit/bab9dafc5c7c821354958b0aaaa599e44e9568fc))
* **deps:** bump brace-expansion from 1.1.11 to 1.1.21 ([#1285](https://github.com/elefan-grenoble/gestion-compte/issues/1285)) ([3d8cc31](https://github.com/elefan-grenoble/gestion-compte/commit/3d8cc3100ba931f4e9ae0cbff7dc47c2d27aded1))
* **deps:** bump cookie and express ([#1384](https://github.com/elefan-grenoble/gestion-compte/issues/1384)) ([7a46bd5](https://github.com/elefan-grenoble/gestion-compte/commit/7a46bd5ce93aa1ec8d7293a6331cca29b7dd2a8d))
* **deps:** migration de materialize-css 1.0.0 vers @materializecss/materialize 1.1.0 ([#1360](https://github.com/elefan-grenoble/gestion-compte/issues/1360)) ([f16696d](https://github.com/elefan-grenoble/gestion-compte/commit/f16696db82af228f7d952d6c78471e5860ba6264))
* **dev:** ajouter pre-commit et analyser les secrets en CI ([#1400](https://github.com/elefan-grenoble/gestion-compte/issues/1400)) ([1501ce3](https://github.com/elefan-grenoble/gestion-compte/commit/1501ce399037a531f620df3d1500229d00cb2dec))
* **docker:** couvrir la mise à jour et ne plus tourner hors du dossier jetable ([e527c0f](https://github.com/elefan-grenoble/gestion-compte/commit/e527c0f5fccec623fc875729f907b077c12fa98f))
* **docker:** couvrir la restauration documentée ([73e3b96](https://github.com/elefan-grenoble/gestion-compte/commit/73e3b963446f583e37f79bd2f5896f3be2dc72d5))
* **docker:** couvrir les sauvegardes et durcir le test de fumée ([e088151](https://github.com/elefan-grenoble/gestion-compte/commit/e088151afdc6fb3cb9b8ca544af8cd50b550e870))
* **docker:** écarter les fichiers de configuration à toute profondeur ([e20f54c](https://github.com/elefan-grenoble/gestion-compte/commit/e20f54c318f34c1bc10b8327eac251b8cbce350b))
* **docker:** exclure du contexte de build les secrets, dépendances et artefacts ([928419c](https://github.com/elefan-grenoble/gestion-compte/commit/928419ccda0096a2513da60a31916105a6942ab2))
* **docker:** images de production prod (php-fpm) et web (Caddy) ([f88cf15](https://github.com/elefan-grenoble/gestion-compte/commit/f88cf1555c57e567d583fb98e4251cae8fa6d68b))
* **docker:** isoler le test de fumée et le rendre fail-closed ([c96f757](https://github.com/elefan-grenoble/gestion-compte/commit/c96f7571d0ca8d83abc0cb6727e468e04cae6ecb))
* **docker:** labels OCI sur les images publiées ([#1429](https://github.com/elefan-grenoble/gestion-compte/issues/1429)) ([34e4491](https://github.com/elefan-grenoble/gestion-compte/commit/34e4491116f963c0f0a14ff3e926b739311b92dd))
* **docker:** ne pas télécharger le binaire Cypress dans l'étage assets ([ef29fea](https://github.com/elefan-grenoble/gestion-compte/commit/ef29fea23c1dd674fe075c01776e2c43932b6d1f))
* **docker:** ne plus sourcer la configuration générée du test de fumée ([1369cc6](https://github.com/elefan-grenoble/gestion-compte/commit/1369cc6bc761816d0f5ad3ffbcd893e81daeb50e))
* **docker:** rendre la couverture de la restauration non vacueuse ([754b7da](https://github.com/elefan-grenoble/gestion-compte/commit/754b7da7057f6cf2399e08c17b2c10ffe43d9302))
* **docker:** réserver pcov à l'image de tests ([692a047](https://github.com/elefan-grenoble/gestion-compte/commit/692a0475b522fee52790ad251e432b3be7230614))
* **docker:** test de fumée de la stack de production ([207d734](https://github.com/elefan-grenoble/gestion-compte/commit/207d7347f4e4ef60fb8bc96fc8d5a364d73c4b90))
* **docker:** vérifier que la migration tourne avec php seul ([59ff8c4](https://github.com/elefan-grenoble/gestion-compte/commit/59ff8c40a507236d665ce73346867c9e7bb47d2b))
* **e2e:** afficher le contenu de la section des créneaux quand aucune carte de créneau n'est trouvée ([134afe5](https://github.com/elefan-grenoble/gestion-compte/commit/134afe5016aede4473d79e5c7928472e275d3a43))
* **e2e:** asserter le flash exact de réservation dans la spec de libération de créneau par l'admin ([c9b7f47](https://github.com/elefan-grenoble/gestion-compte/commit/c9b7f4726efc12b41f19e38e655651ebdcfb6370))
* **e2e:** attendre aussi l'expiration du cache de résultat après la libération du créneau ([831956f](https://github.com/elefan-grenoble/gestion-compte/commit/831956f02e376dd6de9abc287694c60c6aa2bafe))
* **e2e:** attendre l'expiration du cache de résultat de 5 s des créneaux du membre avant de libérer ([7dc76c4](https://github.com/elefan-grenoble/gestion-compte/commit/7dc76c403b1b6d1b5f02def300bf5368915c466f))
* **e2e:** attendre la connexion admin avant de visiter la page membre ([dc765f8](https://github.com/elefan-grenoble/gestion-compte/commit/dc765f8e9ba3478b16ad2c11da520a4a8255c8ef))
* **e2e:** échouer bruyamment au lieu d'ignorer, d'attendre ou d'avaler les erreurs ([7b1f32d](https://github.com/elefan-grenoble/gestion-compte/commit/7b1f32d9a5c60da630fd7612d71f3dcbd47fde1e))
* **e2e:** lire le numéro de membre du membre réservant depuis la page d'accueil ([0c6f694](https://github.com/elefan-grenoble/gestion-compte/commit/0c6f69460dbcaa8e750d4922a4fc7b05767a6bdd))
* **e2e:** ouvrir la section des créneaux de la page membre avant de libérer un créneau ([80c2991](https://github.com/elefan-grenoble/gestion-compte/commit/80c2991b0bb5d72e1626a1240e1c4b23a13c5d8d))
* **e2e:** réinitialisation de mot de passe, auto-inscription, bénéficiaires et libération de créneau par l'admin ([58e985d](https://github.com/elefan-grenoble/gestion-compte/commit/58e985d5fddb3eab3e530604e4f2bd1776343851))
* **e2e:** saisie forcée dans les formulaires Materialize de la spec d'auto-inscription ; suppression du cas de code mal formé (l'application répond 500) ([07842be](https://github.com/elefan-grenoble/gestion-compte/commit/07842be038d3d5d60ab3a35eb7f48d71acd20f6c))
* **e2e:** scinder la spec de libération de créneau par l'admin en deux tests (le membre réserve, l'admin libère) ([bceb0d5](https://github.com/elefan-grenoble/gestion-compte/commit/bceb0d5db14a51a72b474db6ec65fed6c3265f4b))
* échouer quand un test incomplet cite un constat absent du TODO ([c3aed28](https://github.com/elefan-grenoble/gestion-compte/commit/c3aed284d1ae8362c2dcaeedbd992c24b905cde0))
* épingler les actions par SHA, seuil de couverture des lignes modifiées, composer audit, reset de la base E2E ([4021023](https://github.com/elefan-grenoble/gestion-compte/commit/402102388f9d4c8f29a2c0350e6a26440e661fc6))
* exécuter PHPUnit sur PHP 7.4 et 8.1 et publier la couverture ([76aeed9](https://github.com/elefan-grenoble/gestion-compte/commit/76aeed90e5c043426e83e4279badcbbea85657f9))
* faire asserter aux tests PHPUnit trompeurs ce qu'ils prétendent ([1735144](https://github.com/elefan-grenoble/gestion-compte/commit/17351442be0b6f2b9e40fe66e82b93e994f94b05))
* Faire hériter les contrôleurs de `AbstractController` et plus de `Controller`. ([eda5a43](https://github.com/elefan-grenoble/gestion-compte/commit/eda5a43a5decd2621bfc1bf941527bb43e2b5dbd))
* faire remonter les dépréciations (SYMFONY_DEPRECATIONS_HELPER=weak) ([b9af53e](https://github.com/elefan-grenoble/gestion-compte/commit/b9af53e2fd94528a1e6214e72dab9e03b11f2e0f))
* faire vérifier aux tests trompeurs ce qu'ils annoncent et fiabiliser les specs Cypress ([1edd5ff](https://github.com/elefan-grenoble/gestion-compte/commit/1edd5ff8938dca411be7f14e5fb23d787f2f0c28))
* figer les failles de sécurité ouvertes sur leur comportement sécurisé ([44f54ee](https://github.com/elefan-grenoble/gestion-compte/commit/44f54ee2b11490125b4396f642bd950bef49e6da))
* fixtures déterministes, isolation transactionnelle et matrice CI PHP 7.4/8.1 ([d038e82](https://github.com/elefan-grenoble/gestion-compte/commit/d038e82e271cccc70eacf24136d9425d3c8192b0))
* **Formation:** Ne plus hériter de FOS\UserBundle\Model\Group qui est déprécié depuis symfony 2.2. ([fbbf24a](https://github.com/elefan-grenoble/gestion-compte/commit/fbbf24ac0f61782e059df24af407f0a75d20ae63))
* hacher les mots de passe au coût bcrypt minimal en environnement de test ([aeeab24](https://github.com/elefan-grenoble/gestion-compte/commit/aeeab243b937e804c9a04e525d2aeff37233b1c6))
* **horaires:** réduire les tests du statut selon les créneaux ([e5381ca](https://github.com/elefan-grenoble/gestion-compte/commit/e5381ca7719130b8316789bcb3e6c1cee1a0ad59))
* **horaires:** retirer le stub findByDay devenu inutile ([97a0a60](https://github.com/elefan-grenoble/gestion-compte/commit/97a0a60f4712dd611202abb0b4d504139c012abd))
* improve and fix test suite for Symfony 4 ([#1204](https://github.com/elefan-grenoble/gestion-compte/issues/1204)) ([#1205](https://github.com/elefan-grenoble/gestion-compte/issues/1205)) ([bb68c4f](https://github.com/elefan-grenoble/gestion-compte/commit/bb68c4f42c17206c2790ddd7d0d20403a0e761f1))
* initialisation de la graine des tirages aléatoires des fixtures en environnement de test ([008a64b](https://github.com/elefan-grenoble/gestion-compte/commit/008a64bcba918bf1b0b721d0a4be37de5b40442f))
* installation de php-cs-fixer ([#1187](https://github.com/elefan-grenoble/gestion-compte/issues/1187)) ([ce7b91c](https://github.com/elefan-grenoble/gestion-compte/commit/ce7b91c9d5991833a169f6549d19c8167bca1543))
* laisser PHPUnit mesurer la couverture ([546c954](https://github.com/elefan-grenoble/gestion-compte/commit/546c954e8e7b4e1aee056b96126995f775766448))
* **mails:** ligne vide avant le try (php-cs-fixer) ([5e35673](https://github.com/elefan-grenoble/gestion-compte/commit/5e356731db6f82dd892fd3870c68635146dcf8e0))
* **mails:** renommer SentEmail en EmailLog ([634f8fd](https://github.com/elefan-grenoble/gestion-compte/commit/634f8fd40389b787a6e58b9d6f4f6df3078d6545))
* **membres:** couvrir la recherche, les adhésions et les exemptions avant PHP 8.3 ([#1433](https://github.com/elefan-grenoble/gestion-compte/issues/1433)) ([d792b9f](https://github.com/elefan-grenoble/gestion-compte/commit/d792b9fa34ee7b9bf301c63ae89d113cbe8ede51))
* **migration:** relire en PHP 8.3 les données écrites en 7.4 ([#1436](https://github.com/elefan-grenoble/gestion-compte/issues/1436)) ([aaaba42](https://github.com/elefan-grenoble/gestion-compte/commit/aaaba42b6be92c43dd1f81254ec7df6fd9c6c68e))
* ne lancer la CI que sur les PR et sur main ([#1349](https://github.com/elefan-grenoble/gestion-compte/issues/1349)) ([8e62b64](https://github.com/elefan-grenoble/gestion-compte/commit/8e62b64f13a24c2e6282a458e526ca2981c30f1d))
* ne pas étiqueter latest une préversion ([6021d00](https://github.com/elefan-grenoble/gestion-compte/commit/6021d00e0a1fd08645038652098a5ced54e3a949))
* **phpstan:** supprimer les entrées de la baseline des défauts corrigés, typer le nouveau code ([4069509](https://github.com/elefan-grenoble/gestion-compte/commit/4069509d5aad97904b0059af7ab797bce42c34e1))
* publier les images des releases créées par release-please ([088dc40](https://github.com/elefan-grenoble/gestion-compte/commit/088dc4024beacc1a433c82a351259da9b2addc76))
* renommage de la branche master en main ([#1283](https://github.com/elefan-grenoble/gestion-compte/issues/1283)) ([a073bac](https://github.com/elefan-grenoble/gestion-compte/commit/a073bacd0e6c275bd23e4e6ed8187cb30e7cf783))
* rollback de ce que chaque test démarrant le Kernel écrit en base de données ([6502279](https://github.com/elefan-grenoble/gestion-compte/commit/65022795b4b652c79f7c83a64773ca7999493c27))
* **security:** vérifier l'accès anonyme et par rôle sur toutes les routes et figer les failles ouvertes ([7ef3afb](https://github.com/elefan-grenoble/gestion-compte/commit/7ef3afb33428a97119443e74a9194603f938e569))
* **shift:** retirer jeton inutilisé liens créneau pré-réservé ([#1426](https://github.com/elefan-grenoble/gestion-compte/issues/1426)) ([ee24b38](https://github.com/elefan-grenoble/gestion-compte/commit/ee24b3852f46f15cfc1fb4d9bbcb14545be6c239))
* **shift:** tester le placement sur un vrai lundi du magasin ([1fa7908](https://github.com/elefan-grenoble/gestion-compte/commit/1fa7908327fed85db26f9f7621653a2cd861af81))
* **shift:** typer FormationOrNewType et ajuster la baseline PHPStan ([bd3a3d3](https://github.com/elefan-grenoble/gestion-compte/commit/bd3a3d3aad869c399bfbdb9e58e6e944af51113b))
* tester avec la configuration de Scopeli ([#1447](https://github.com/elefan-grenoble/gestion-compte/issues/1447)) ([db6069e](https://github.com/elefan-grenoble/gestion-compte/commit/db6069ea575a5a8ce3aac17651d58ad366aa58a0))
* tester sur MariaDB 10.11 ([0de8461](https://github.com/elefan-grenoble/gestion-compte/commit/0de846114f33d9a16426f92f731f9e666553bee3))
* tester sur MariaDB 10.11 ([9fd2842](https://github.com/elefan-grenoble/gestion-compte/commit/9fd2842821e30d11bb2f0ec5ac8a294103de9446))
* **tests:** appliquer php-cs-fixer aux tests de commandes ([cf12198](https://github.com/elefan-grenoble/gestion-compte/commit/cf121988c3cbf29f9c3e0a8efdce1f36ccee510e))
* use pull_request for the PR title check ([#1390](https://github.com/elefan-grenoble/gestion-compte/issues/1390)) ([2c44a0b](https://github.com/elefan-grenoble/gestion-compte/commit/2c44a0b57d00d7205df91ed56eec6ae6b9355a59))
* vérifier l'accès anonyme sur toutes les routes ([66f1e7c](https://github.com/elefan-grenoble/gestion-compte/commit/66f1e7cfcdfa077055020428f18c5915fec5ae63))
* vérifier les pages d'administration pour chaque rôle ([614caa8](https://github.com/elefan-grenoble/gestion-compte/commit/614caa8d1886aab1469de7a942f3c23a4a0ad74a))


### Documentation

* Added link to new test guide in README.md ([#1215](https://github.com/elefan-grenoble/gestion-compte/issues/1215)) ([4a35bb7](https://github.com/elefan-grenoble/gestion-compte/commit/4a35bb798c1bc492b4aae6232f5ce8e2731b3b57))
* ajout du guide de la suite de tests (doc/tests.md) ([f85b78f](https://github.com/elefan-grenoble/gestion-compte/commit/f85b78f531c0d1ffa70090ca13bcd27fbb5e1b33))
* **audit:** technical audit — documentation, functional specs, prioritized TODO ([#1234](https://github.com/elefan-grenoble/gestion-compte/issues/1234)) ([3e9098b](https://github.com/elefan-grenoble/gestion-compte/commit/3e9098beb6200c24e7abd1e203af757bfcb5eafc))
* consolider les constats de la suite de tests dans TODO-PRIORISEE.md ([da8d6e5](https://github.com/elefan-grenoble/gestion-compte/commit/da8d6e5a0bdc2c3d3ac6fd54fe2c648792b633f4))
* consolider les constats de la suite de tests et ajouter le guide des tests ([00be33a](https://github.com/elefan-grenoble/gestion-compte/commit/00be33ae9b1ee95a3d46786059cdbffb29f93aab))
* décrire les helpers de tests de sécurité ([6f00d02](https://github.com/elefan-grenoble/gestion-compte/commit/6f00d0252c32283c574707e600406fefab46157e))
* décrire les suites de tests, l'isolation et les helpers ([86a3f58](https://github.com/elefan-grenoble/gestion-compte/commit/86a3f588a7e84de8f6807c4c7ba08853aa334c87))
* **deploy:** lister les actions d'exploitation des correctifs de sécurité ([e1862b6](https://github.com/elefan-grenoble/gestion-compte/commit/e1862b6890011354924597b14e9e975a93b69252))
* **docker:** appliquer BACKUP_DIR à la rétention, à la copie et au retour arrière ([48384d2](https://github.com/elefan-grenoble/gestion-compte/commit/48384d268c3a8afd1e3b64be46aebcc3dd29995e))
* **docker:** après un migrate échoué, restaurer plutôt que relancer l'ancien code ([b866aee](https://github.com/elefan-grenoble/gestion-compte/commit/b866aeed5c23cbf95d7fc3279b5d61180aaaca69))
* **docker:** cohérence de la bascule et du retour arrière vers un nouveau serveur ([1717087](https://github.com/elefan-grenoble/gestion-compte/commit/17170877b3b4134fad44760bb008a7bfe0cbe54d))
* **docker:** compléter le retour arrière de la migration ([564b8c4](https://github.com/elefan-grenoble/gestion-compte/commit/564b8c419678b660c87c566929f499d670c1e930))
* **docker:** mode proxy, suppression des exports et rendu de la migration ([5e05ac2](https://github.com/elefan-grenoble/gestion-compte/commit/5e05ac2ddb267f5ffc8dd06dfde67693c70f1008))
* **docker:** ne détruire la base qu'une fois son état actuel gardé ([da0f1ac](https://github.com/elefan-grenoble/gestion-compte/commit/da0f1ac85da90c2c74ba8ed4fbee45f0d253f557))
* **docker:** ne redémarrer web et cron qu'une fois le schéma migré ([e5fd2a0](https://github.com/elefan-grenoble/gestion-compte/commit/e5fd2a0e27386eb8560ec3eeac76ef9f80d36f65))
* **docker:** recette avant l'ouverture du trafic, sans arrêter un PHP-FPM partagé ([fc606c3](https://github.com/elefan-grenoble/gestion-compte/commit/fc606c37cb8e454ac7641dd109df3018c21e34d7))
* **docker:** restaurer dans une base vide, application arrêtée ([90bd7fa](https://github.com/elefan-grenoble/gestion-compte/commit/90bd7fa2de00bcf1114e15a42120ad85e0ff0fd9))
* **docker:** sauvegardes lisibles par root seulement ([ac07807](https://github.com/elefan-grenoble/gestion-compte/commit/ac07807a1b65075ab90bbe6cbb7cb4431a7b1f7f))
* **docker:** suites de revue des guides, de la CI et du test de fumée ([#1380](https://github.com/elefan-grenoble/gestion-compte/issues/1380)) ([0a9fed6](https://github.com/elefan-grenoble/gestion-compte/commit/0a9fed63d9a2f3181f25282b1158e1e30fb87e5e))
* **docker:** super administrateur, restauration et migration entre deux serveurs ([3be0d55](https://github.com/elefan-grenoble/gestion-compte/commit/3be0d556b6d0f4723dceb4f24018d7a7d9edab7b))
* **docker:** vérifier la copie des fichiers envoyés ([03a2db4](https://github.com/elefan-grenoble/gestion-compte/commit/03a2db4030f1f918e9e31391f0df3a1c980afb5c))
* document the super admin password setup for local installs ([d7bdd32](https://github.com/elefan-grenoble/gestion-compte/commit/d7bdd32d240306297222f92c68432c56cffe46a1))
* fiabiliser sauvegardes, migration et mode derrière un proxy ([674db8b](https://github.com/elefan-grenoble/gestion-compte/commit/674db8b99b0a7a484ae323493b749f8b4577c590))
* installation Docker de production et migration depuis le serveur ([9a885dd](https://github.com/elefan-grenoble/gestion-compte/commit/9a885dd1520f18618b6a89847432fa32f103ce16))
* **install:** fix YOUR_INSTALL_DIR_ABSOLUTE_PATH typo in crontab example ([#1438](https://github.com/elefan-grenoble/gestion-compte/issues/1438)) ([e2a8915](https://github.com/elefan-grenoble/gestion-compte/commit/e2a8915a2dcc58f4431574350026803eca7448bf))
* **todo:** expliquer pourquoi C-SEC-1 et I-BUG-11 restent ouverts après le lot 8 ([0afb95d](https://github.com/elefan-grenoble/gestion-compte/commit/0afb95d2977af68e26b52e377bd20cf0f67f08a3))

## [1.47.2](https://github.com/elefan-grenoble/gestion-compte/compare/v1.47.1...v1.47.2) (2026-01-24)


### Corrections (bugs, typos...)

* erreur 500 sur le planning, form inexistant ([#1157](https://github.com/elefan-grenoble/gestion-compte/issues/1157)) ([4cf0bac](https://github.com/elefan-grenoble/gestion-compte/commit/4cf0bac7b82cf9fa79a804df3dd0a8ed6dbbbcfd))


### Technique

* ajout d'une Github Action pour assign automatiquement l'auteur ([#1115](https://github.com/elefan-grenoble/gestion-compte/issues/1115)) ([2f64030](https://github.com/elefan-grenoble/gestion-compte/commit/2f64030f5d2a6c1da53aa48a4d0fec52c561a26b))
* **master:** release 1.47.1 ([#1163](https://github.com/elefan-grenoble/gestion-compte/issues/1163)) ([39c7d3f](https://github.com/elefan-grenoble/gestion-compte/commit/39c7d3fde3d5df039a4bfb9a6742db4d2d5b041f))
* release 1.47.2 ([43edf01](https://github.com/elefan-grenoble/gestion-compte/commit/43edf0150616dc24418986eef12a780adbbf44f5))
* **release-please:** ajout d'une Github Action pour vérifier le nom des PR (conventional commits) ([#1162](https://github.com/elefan-grenoble/gestion-compte/issues/1162)) ([1ce5cf8](https://github.com/elefan-grenoble/gestion-compte/commit/1ce5cf820efe2b76144e4e0635a9faa37c7d508c))
* **release-please:** il manquait le fichier release-please-manifest.json. suite à [#1049](https://github.com/elefan-grenoble/gestion-compte/issues/1049) & [#1155](https://github.com/elefan-grenoble/gestion-compte/issues/1155) ([bca65ed](https://github.com/elefan-grenoble/gestion-compte/commit/bca65edabacaaa3574c48af33d63d14f28aa99d8))
* **release-please:** maj de la config à la v4 (depuis la v3) ([#1155](https://github.com/elefan-grenoble/gestion-compte/issues/1155)) ([beff8ca](https://github.com/elefan-grenoble/gestion-compte/commit/beff8caf376f8aa7146885cf7181f23a8dedb760))
* **stale:** maj à la v10. ajout de commentaires dans la config ([#1158](https://github.com/elefan-grenoble/gestion-compte/issues/1158)) ([4eaba83](https://github.com/elefan-grenoble/gestion-compte/commit/4eaba836692a845c05c13854712b03bfe5a4fe57))

## [1.47.1](https://github.com/elefan-grenoble/gestion-compte/compare/v1.47.0...v1.47.1) (2025-12-10)


### Corrections (bugs, typos...)

* erreur 500 sur le planning, form inexistant ([#1157](https://github.com/elefan-grenoble/gestion-compte/issues/1157)) ([4cf0bac](https://github.com/elefan-grenoble/gestion-compte/commit/4cf0bac7b82cf9fa79a804df3dd0a8ed6dbbbcfd))
* Les noms des adhérents ne sont plus visible dans la gestion des créneaux ([#1154](https://github.com/elefan-grenoble/gestion-compte/issues/1154)) ([689492c](https://github.com/elefan-grenoble/gestion-compte/commit/689492c899ca003e465192b23940046ecfd3d206)), closes [#1153](https://github.com/elefan-grenoble/gestion-compte/issues/1153)


### Technique

* ajout d'une Github Action pour assign automatiquement l'auteur ([#1115](https://github.com/elefan-grenoble/gestion-compte/issues/1115)) ([2f64030](https://github.com/elefan-grenoble/gestion-compte/commit/2f64030f5d2a6c1da53aa48a4d0fec52c561a26b))
* **release-please:** ajout d'une Github Action pour vérifier le nom des PR (conventional commits) ([#1162](https://github.com/elefan-grenoble/gestion-compte/issues/1162)) ([1ce5cf8](https://github.com/elefan-grenoble/gestion-compte/commit/1ce5cf820efe2b76144e4e0635a9faa37c7d508c))
* **release-please:** il manquait le fichier release-please-manifest.json. suite à [#1049](https://github.com/elefan-grenoble/gestion-compte/issues/1049) & [#1155](https://github.com/elefan-grenoble/gestion-compte/issues/1155) ([bca65ed](https://github.com/elefan-grenoble/gestion-compte/commit/bca65edabacaaa3574c48af33d63d14f28aa99d8))
* **release-please:** maj de la config à la v4 (depuis la v3) ([#1155](https://github.com/elefan-grenoble/gestion-compte/issues/1155)) ([beff8ca](https://github.com/elefan-grenoble/gestion-compte/commit/beff8caf376f8aa7146885cf7181f23a8dedb760))
* **stale:** maj à la v10. ajout de commentaires dans la config ([#1158](https://github.com/elefan-grenoble/gestion-compte/issues/1158)) ([4eaba83](https://github.com/elefan-grenoble/gestion-compte/commit/4eaba836692a845c05c13854712b03bfe5a4fe57))

## [v1.45.7](https://github.com/elefan-grenoble/gestion-compte/compare/v1.45.6...v1.45.7) (2023-11-17)

* Créneaux : Alertes : refactoring de l'envoi via l'EmailingEventListener & MattermostEventListener by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1057
* Membre : pouvoir rajouter la notion de volant by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1058
* Membre (coté admin) : améliore la fermeture / ré-ouverture de compte by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1062
* Membre (coté admin) : pouvoir modifier le statut fixe / volant by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1061
* Admin : petites améliorations sur la page filtre des ambassadeurs by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1063
* Membre fixe/volant : afficher des messages pour les cas particuliers by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/999
* Test fonctionnel : import des users par CSV en ligne de commande by @samueleyre in https://github.com/elefan-grenoble/gestion-compte/pull/1059
* Améliorer la commande d'anonymisation de la base de données by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1066
* Mise à jour de la documentation : git, maj by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1047
* Générer le fichier CHANGELOG.md by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1069
* Ajout de set_locale pour les commandes by @petitalb in https://github.com/elefan-grenoble/gestion-compte/pull/1068
* Correction de la dépendance des fixtures en prod by @samueleyre in https://github.com/elefan-grenoble/gestion-compte/pull/1071

## [v1.45.6](https://github.com/elefan-grenoble/gestion-compte/compare/v1.45.5...v1.45.6) (2023-10-27)

* Événements : Procurations : refactoring de l'envoi de l'e-mail de confirmation by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1040
* Créneaux : Rappel : refactoring de l'envoi via l'EmailingEventListener by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1044
* Répare les tests sur ShiftService by @samueleyre in https://github.com/elefan-grenoble/gestion-compte/pull/1052
* Membre (coté Admin) : petits refactoring (template pour status_icon, cacher beneficiary_count si pas pertinent) by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1053
* Page "À propos" by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1048
* Badgeuse : optimisations et améliorations by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1054
* Created the first fixtures for the main tables of the application by @samueleyre in https://github.com/elefan-grenoble/gestion-compte/pull/1046
* Script pour réparer les créneaux sans poste type by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1055

## [v1.45.5](https://github.com/elefan-grenoble/gestion-compte/compare/v1.45.4...v1.45.5) (2023-10-23)

* Profile : pouvoir afficher son historique de postes fixes annulés by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1037
* Membre (coté admin) : pouvoir afficher l'historique de ses postes fixes annulés by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1038
* Admin : nouvelle page qui liste les bénéficiaires fixes sans créneau fixe by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1039
* Langue : forcer le Français en langue par défaut by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1032
* Semaine type : répare la fonction de duplication d'un jour entier by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1043

## [v1.45.4](https://github.com/elefan-grenoble/gestion-compte/compare/v1.45.3...v1.45.4) (2023-10-17)

* Compte épargne
  * répare à nouveau l'erreur de début de cycle by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1010
  * lors de la validation d'un créneau, ne pas passer l'info du créneau dans le log du compteur épargne by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1017
  * nouveau paramètre permettant au membre d'annuler son créneau même si il n'a pas suffisamment d'épargne by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1030
* Créneaux
  * réparer & améliorer le processus de pré-réservation de créneaux by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1024
  * petites améliorations de sécurité by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1029
  * réorganisé un peu le fichier by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1031
  * nouveau paramètre pour configurer le délai de pré-reservation by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1034
* Événements
  * pouvoir mettre en avant sur la page d'accueil by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1025
  * améliorations sur les procurations by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1026
  * améliorations pour les utilisateurs anonymes by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1027
  * améliorations supplémentaires sur les procurations by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1028
* Horaires d'ouverture : pouvoir configurer les messages du bandeau Ouvert / Fermé by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1011
* Admin :
  * Membre : pouvoir afficher l'historique de ses créneaux annulés by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1012
  * Filtre sur les membres : améliorer la liste des membres en retard de créneaux by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1014
  * Filtre sur les membres : améliorer la liste des membres en retard d'adhésion ou de ré-adhésion by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1019
  * Adhésion : afficher un message pour les membres sans adhésions by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1002
* Pouvoir définir le champ createdAt de façon arbitraire by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1015
* Refactoring
  * Compteur : bouger le tableau dans un template dédié by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1013
  * renommer MembershipShiftExemptionController en AdminMembershipShiftExemptionController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1022
  * renommer ShiftExemptionController en AdminShiftExemptionController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1023
* Mise à jour de la documentation d'installation by @samueleyre in https://github.com/elefan-grenoble/gestion-compte/pull/1033

### New Contributors

* @samueleyre made their first contribution in https://github.com/elefan-grenoble/gestion-compte/pull/1033

## [v1.45.3](https://github.com/elefan-grenoble/gestion-compte/compare/v1.45.2...v1.45.3) (2023-09-22)

* Compte épargne :
  * corrige l'affichage sur la badgeuse by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/991
  * ne pas incrémenter tout de suite si la coop ne valide pas les créneaux by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/1001
  * répare une erreur en début de cycle by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/990
* Adhésion :
  * améliorations sur la page "Adhésion rapide" (en particulier si la coop a 1 seul bénéficiaire par membre) by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/996
* Documentation :
  * mise à jour du README
  * nouvelles pages dans le Wiki

## [v1.45.2](https://github.com/elefan-grenoble/gestion-compte/compare/v1.45.1...v1.45.2) (2023-09-13)

* Membre & Profil
  * améliorations de la gestion des badges by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/978
* Badgeuse
  * mise à jour des messages lorsque le membre scan son badge by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/980
* Evénements
  * améliorer l'affichage pour les événements en cours by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/985
* Horaires d'ouverture
  * pouvoir indiquer un jour fermé by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/981
  * ajouter un badge à coté des horaires d'ouvertures actives by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/987
  * afficher un bandeau ouvert/fermé en fonction des données by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/886
* Fermetures exceptionnelles
  * améliorer l'affichage pour les fermetures en cours by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/986

## [v1.45.1](https://github.com/elefan-grenoble/gestion-compte/compare/v1.45.0...v1.45.1) (2023-09-02)

* Gestion des utilisateurs
  * Profile : afficher la section Adhésion by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/972
  * Admin : nouvelle section "informations diverses" by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/971
  * Admin : améliorer la section "Notes" by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/973
  * Admin : améliorations de l'affichage des créneaux by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/975
* Evénements
  * pouvoir ajouter des liens dans le widget by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/960
* Horaires d'ouverture
  * pouvoir définir le type d'horaire by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/964
* Fermetures exceptionnelles
  * pouvoir générer un widget by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/967
  * séparer index & list by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/976
  * autoriser la suppression des fermetures futures by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/977
* Période
  * améliorer encore l'affichage lorsque cycle_type n'est pas défini by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/961
* Exemption
  * afficher un badge dans la card utilisateur by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/969
* Tech
  * Refactoring : séparer OpeningHourController et AdminOpeningHourController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/959
  * Refactoring : renommer EventKindController en AdminEventKindController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/962
  * Refactoring : renommer ClosingExceptionController en AdminClosingExceptionController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/966
  * Materialize CSS : traduction du datepicker by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/965
  * Répare l'affichage des formfields "markdown" dans les modals by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/974

## [v1.45.0](https://github.com/elefan-grenoble/gestion-compte/compare/v1.44.7...v1.45.0) (2023-08-22)

* Gestion des utilisateurs
  * améliorer la liste des utilisateurs admin by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/905
  * nouvelle page avec la liste des utilisateurs non-membres by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/906
  * Bénéficiaire : ne pas cacher les informations qui débordent by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/930
  *  Profile : pouvoir afficher son historique de créneaux annulés by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/862
  * Profile : améliorer la modale d'association de son badge by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/911
* Evénements
  * améliorer l'affichage du titre lorsqu'il y a une image by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/904
* Configuration
  * Admin : cacher les annulations de postes fixes si l'épicerie n'utilise pas la notion de fixe by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/939
  * Période : afficher ABCD seulement si cycle_type est défini by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/933
  * Adhésion : nouveau paramètre pour afficher/cacher le bouton 'Nouvelle adhésion' by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/929
* Horaires d'ouverture
  * pouvoir générer un widget by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/931
* Header : ouvrir les liens dans un nouvel onglet by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/932
* MaterializeCSS : améliorer l'affichage de l'autocomplete by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/910
* fix display for "Relances Créneaux" using dynamic registration date (#901) by @janssens in https://github.com/elefan-grenoble/gestion-compte/pull/913

## 2023-06-28 (v1.44.7)

* Fermetures exceptionnelles
  * Nouvelle entité pour les stocker by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/889
  * Prendre en compte les fermetures exceptionnelles au moment de la génération des créneaux by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/890
  * Pouvoir donner une raison à la fermeture exceptionnelle by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/891
* Horaires d'ouverture : améliorer l'affichage des heures rondes by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/885
* Formations & Postes : ajout du champ created_by by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/892
* Créneaux : autoriser la suppression d'un bucket si use_time_log_saving by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/893
* Admin : message d'information sur la page qui liste les rôles by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/894
* Réparations de bugs : https://github.com/elefan-grenoble/gestion-compte/commit/729897e88fb74258ee6677793b168f31e1909630 , https://github.com/elefan-grenoble/gestion-compte/commit/45764b8b59f774540bf11f4de6fda6d782272c3d , https://github.com/elefan-grenoble/gestion-compte/commit/bcdccc03528cd5185560e427d9ae4d445ca5a829

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.44.6...v1.44.7

## 2023-06-09 (v1.44.6)

* Evénements
  * Page détail by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/876
  * Permettre aux ROLE_PROCESS_MANAGER de les créer & modifier by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/880
  * Nouveau champ pour indiquer le lieu by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/882
  * Rendre le champ description facultatif by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/883
  * Améliorations sur la création de widgets by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/874
* Refactoring
  * Séparer EventController & AdminEventController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/875
  * Séparer PeriodController & AdminPeriodController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/878
* Admin
  * Nouveau filtre des membres par "a un créneau fixe" by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/872
  * Nouveau filtre des membres par "s'est inscrit à un créneau" by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/873
* Widget : enlever les marges by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/877
* Fix days format in shift renewal email by @phfroidmont in https://github.com/elefan-grenoble/gestion-compte/pull/863

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.44.5...v1.44.6

## 2023-05-20 (v1.44.5)

Home
* Nouveau contenu dynamique au bas de la page d'accueil by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/870
* Homogénéiser le wording (utiliser Ton au lieu de Mon) by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/868

E-mails
* Nouveau contenu dynamique pour l'email de pré-adhésion by @phfroidmont in https://github.com/elefan-grenoble/gestion-compte/pull/854

Evénements
* Rendre la liste publique au membres by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/855

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.44.4...v1.44.5

## 2023-05-18 (v1.44.4)

* Admin
  * Compteur temps : utiliser la méthode DELETE lors de la suppression by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/856
  * Membre : modale de confirmation lors de la suppression d'un compte by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/857
  * PeriodPosition : popup de confirmation lors de la libération d'un poste type by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/861
* Affichage des dates & heures
  * Créneaux : homogénéiser l'affichage de l'intitulé by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/858
  * Cleanup : finaliser l'homogénéisation de l'affichage des dates & heures by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/859
* Logs
  * Semaine type : nouvelle entité PeriodPositionFreeLog pour stocker l'historique des créneaux fixes by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/840
  * Créneaux : nouveau champ ShiftFreeLog.shiftString by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/860

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.44.3...v1.44.4

## 2023-05-14 (v1.44.3)

* Evénements
  * pouvoir créer des widgets by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/837
* Cleanup
  * Refactoring : déplacer Widget dans ShiftController (& JobController) by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/836
  * Semaine type : améliorations d'affichage by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/842
* Optimisations des requêtes SQL (1/4) by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/845
  * Semaine type : optimisations des requêtes SQL by @petitalb in https://github.com/elefan-grenoble/gestion-compte/pull/851
  * Créneaux : optimisation des requêtes SQL by @petitalb in https://github.com/elefan-grenoble/gestion-compte/pull/849
  * Page admin d'un membre : optimisation des requêtes SQL by @petitalb in https://github.com/elefan-grenoble/gestion-compte/pull/850

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.44.2...v1.44.3

## 2023-05-05 (v1.44.2)

* Pouvoir gérer une liste d'horaires d'ouvertures by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/830
* Home : déplacer 'Mon compte' sous 'Mon bénévolat' by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/831
* Événements
  * savoir qui a créé et mis à jour by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/835
* Admin
  * Semaine type : réorganisation de la page de modification d'un créneau type by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/839
  * Créneaux : pouvoir supprimer un bucket seulement si tous les créneaux sont libres by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/838
* Logs
  * Semaine type : savoir qui a créé et mis à jour les créneaux / postes type by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/841

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.44.1...v1.44.2

## 2023-04-23 (v1.44.1)

* Cleanup : homogénéiser la pagination by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/825
* Créneau fixe : afficher le nombre de créneaux effectués by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/808
* Compteur épargne : fin de cycle by @petitalb in https://github.com/elefan-grenoble/gestion-compte/pull/783
* E-mail de confirmation lors de la réservation d'un créneau by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/827
* E-mail de confirmation lors de la libération d'un créneau by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/829

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.44.0...v1.44.1

## 2023-04-19 (v1.44.0)

* Événements
  * Refondu la liste by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/820
  * Nouveau champ 'end' by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/821
  * Nouvelle entité pour définir des types d'événements by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/822
  * Pouvoir définir le type d'événement by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/823
  * Séparer index & liste by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/824
  * Ajout de la pagination sur la page liste by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/826

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.43.5...v1.44.0

## 2023-04-15 (v1.43.5)

* Refactoring : création d'un WidgetController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/810
* Compte épargne : répare la logique de validation   by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/816
* Cleanup : améliorer l'affichage des adhésions by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/815
* Cleanup : améliorer les urls de ServiceController & FormationController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/814
* Cleanup : améliorer les urls de JobController & ClientController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/813
* Cleanup : améliorer les urls de BeneficiaryController & MembershipController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/812
* Refactoring : déplacer le formulaire de contact créneau dans ShiftController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/811
* Admin : nouveau paramètre qui permet d'empêcher les membres de réserver leur propre créneau by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/805
* Afficher les réseaux sociaux dans le footer by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/809

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.43.4...v1.43.5

## 2023-04-05 (v1.43.4)

* Créneau : nouveau champ Shift.createdBy by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/799
* Admin : petit template pour afficher un lien vers le bénéficiaire si il existe by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/800
* Pouvoir gérer une liste de réseaux sociaux by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/803

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.43.3...v1.43.4

## 2023-04-05 (v1.43.3)

* Admin
  * Admin : nouveau paramètre qui permet d'empêcher les membres d'annuler leur propre créneau by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/796
  * Admin : nouveau paramètre qui permet d'empêcher les membres de (in)valider leur propre créneau by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/801
* Logs
  * Semaine type : ajout des champs createdAt by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/794
* Bugfix
  * Semaine type : répare l'url de submit du filtre sur la version anonyme by @symartin in https://github.com/elefan-grenoble/gestion-compte/pull/804

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.43.2...v1.43.3

## 2023-03-27 (v1.43.2)

* Ajout d'une version annonyme de la semaine type (V2) by @symartin in https://github.com/elefan-grenoble/gestion-compte/pull/791
* Compte épargne : nouveau paramètre pour définir un délais minimal pour annuler by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/787
* Créneau fixe : nouveau paramètre pour autoriser l'annulation de créneaux fixes by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/788
* Compte épargne : règles d'utilisation lorsqu'un créneau est libéré by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/793
* Compte épargne : homogénéiser les droits d'annulation d'un créneau (entre membre & admin) by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/792

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.43.1...v1.43.2

## 2023-03-15 (v1.43.1)

* Parameter to disable place IP check by @phfroidmont in https://github.com/elefan-grenoble/gestion-compte/pull/778
* Less restrictive constraints on zip code by @phfroidmont in https://github.com/elefan-grenoble/gestion-compte/pull/779
* Homogénéiser l'affichage des dates by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/777
* Membre : nouveau filtre pour trouver les membres sans adhésion by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/789
* Admin : nouvelle page qui liste les membres sans adhésion by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/790

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.43.0...v1.43.1

## 2023-03-02 (v1.43.0)

* Compte épargne : initialisation by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/767
* Compte épargne : incrémenter après un créneau "extra" validé by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/768
* Compte épargne : mettre à jour le filtre par compteur by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/770
* Compte épargne : décrémenter après un créneau libéré by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/771
* Compte épargne : affichage basique by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/769

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.42.5...v1.43.0

## 2023-02-26 (v1.42.5)

* Reproducible dev environment by @phfroidmont in https://github.com/elefan-grenoble/gestion-compte/pull/762
* Roles : restreindre la suppression de créneaux (et de bucket) aux ADMIN by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/765
* Roles : restreindre la suppression de poste type aux ADMIN by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/766

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.42.4...v1.42.5

## 2023-02-22 (v1.42.4)

* Améliore la mise en avant des nouveaux membres by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/742
* Fix : filtre par dernière adhésion sur la liste des membres by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/744
* Admin : ajout de liens vers les membership by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/743
* Home : remonter l'info d'exemption, créer un template dédié by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/745
* Fix member registration by @phfroidmont in https://github.com/elefan-grenoble/gestion-compte/pull/756
* Semaine type : fix sur le filtre par type de créneau by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/763
* Filtre sur les membres : disable certains champs coté Ambassadeur by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/754
* Home : séparer les template anonyme & connecté by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/746
* Home : cleanup du template by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/747
* Home : section dédié à la (ré)adhésion by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/750
* Planning : afficher tous les créneaux à venir (et non seulement +7 jours) by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/760
* Evenement : nouvelle fonction findFutures dans le Repository by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/764

### New Contributors
* @phfroidmont made their first contribution in https://github.com/elefan-grenoble/gestion-compte/pull/756

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.42.3...v1.42.4

## 2023-02-06 (v1.42.3)

* Shift : fix pouvoir annuler son créneau by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/733
* TimeLog : ne pas toujours supprimer lors de onShiftInvalidated by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/723
* TimeLog : ajouter le beneficiary au ShiftDeletedEvent by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/731
* Accueil : ordonner les créneaux by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/734
* Nouvelle fonction filterBucketsByDayAndJobByFilling() by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/735
* Nouveau controller CardReaderController by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/736
* Twig : cleanup de certaines variables dans les include by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/740
* Config : ajouter les différents états d'un membre dans les paramètres by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/732
* Répare l'affichage des membres en retard d'adhésion by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/741
* Exemption : nouveau filtre par membre by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/739
* Semaine type : pouvoir filtrer par bénéficiaire by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/738

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.42.2...v1.42.3

## 2023-02-01 (v1.42.2)

* TimeLog : modifier la date lors de onShiftValidated by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/722
* Exemptions : filtre basique sur la liste des membres exemptés by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/726
* Annulations : filtre basique sur la liste des créneaux annulés by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/727
* TimeLog : nouveau champ requestRoute by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/730
* Mettre un peu en avant les membres sans adhésions by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/729

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.42.1...v1.42.2

## 2023-01-30 (v1.42.1)

* Renommer shift_dismiss en shift_free by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/721
* Renommer les urls admin de ShiftFreeLog & ShiftExemption by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/725
* Différencier les bucket vérrouillés de complets by @raphodn in https://github.com/elefan-grenoble/gestion-compte/pull/720

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.42...v1.42.1

## 2023-01-28 (v1.42.0)

### Nouveauté

* Ajout d'une entité permettant de sauvegarder l'historique d'annulation des créneaux : `ShiftFreeLog` (PR https://github.com/elefan-grenoble/gestion-compte/pull/702)
** Refactoring, utiliser un EventListener (comme `TimeLogEventListener`) (PR https://github.com/elefan-grenoble/gestion-compte/pull/714)
** Savoir si le créneau libéré était fixe ou pas (PR https://github.com/elefan-grenoble/gestion-compte/pull/724)
** Permettre à un admin de donner une raison lors de l'annulation (PR https://github.com/elefan-grenoble/gestion-compte/pull/713)

### Amélioration

* Améliorations sur les exemptions de créneaux
** Ajouter des icônes dans la liste (PR https://github.com/elefan-grenoble/gestion-compte/pull/707)
** Ajouter un filtre dans la liste des membres (PR https://github.com/elefan-grenoble/gestion-compte/pull/709)
** Remplacer isValid par isCurrent pour clarifier (PR https://github.com/elefan-grenoble/gestion-compte/pull/706)

* Refactoring
** Code entity : cleanup (PR https://github.com/elefan-grenoble/gestion-compte/pull/703)
** Shift : afficher les X derniers cycles (PR https://github.com/elefan-grenoble/gestion-compte/pull/710)
** Shift : cleanup du nom des formulaires (PR https://github.com/elefan-grenoble/gestion-compte/pull/711)
** Shift : enlever le champ 'reason' inutilisé (PR https://github.com/elefan-grenoble/gestion-compte/pull/719)
** Booking : cacher l'option "fixe" aux membres (PR https://github.com/elefan-grenoble/gestion-compte/pull/716)
** TimeLog : TimeLogService, cleanup, refactoring (PR https://github.com/elefan-grenoble/gestion-compte/pull/705)

### Bugfix

* Créneaux : fix pouvoir supprimer le dernier créneau d'un bucket (PR https://github.com/elefan-grenoble/gestion-compte/pull/708)
* Booking : fix ne pas permettre de réserver des shifts déjà pris (PR https://github.com/elefan-grenoble/gestion-compte/pull/717)
* Ré-adhésion : fix date de début (PR https://github.com/elefan-grenoble/gestion-compte/pull/701)
* Shift : fix pouvoir annuler un créneau dans certains cas bizarres (PR https://github.com/elefan-grenoble/gestion-compte/pull/712)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.41.7...v1.42

## 2023-01-05 (v1.41.7)

* Amélioration de l'adhésion by @petitalb in https://github.com/elefan-grenoble/gestion-compte/pull/700

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.41.6...v1.41.7

## 2023-01-04 (v1.41.6)

Nouveauté :
* Nouveau paramètre `max_event_proxy_per_member` pour pouvoir définir le nombre maximal de procurations par compte-membre + gestion des multi procuration si le chiffre est supérieur à 1 (PR #567)

Amélioration :
* Mieux afficher et exporter les procurations (PR #585)
* Tests : ajout de PHPStan (dépendance & CI) (PR #662)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.41.5...v1.41.6

## 2023-01-02 (v1.41.5)

Nouveauté :
* Nouvelle commande `AmbassadorShiftTimeLogCommand.php` permettant d'envoyer par e-mail la liste des bénéficiaires en retard de créneau (PR #647)

Amélioration :
* Ajouter les groups dans l'API utilisée par Nextcloud (PR #697)
* Réériture du code qui filtre l& liste des utilisateurs (présent dans plusieurs vues) (PR #694)
* Mise à jour des annotations `@Route` en vu de Symfony 4 (PR #695)

Bugfix :
* Répare un erreur lors de l'annulation de créneau (PR #696)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.41.4...v1.41.5

## 2022-12-27 (v1.41.4)

Amélioration :
* Améliore l'affichage des logs de temps (PR https://github.com/elefan-grenoble/gestion-compte/pull/692)
* Admin : mini modifs de wording pour homogénéiser (PR https://github.com/elefan-grenoble/gestion-compte/pull/691)
* Mise à jour de Materialize CSS à la v1.2.1 (PR https://github.com/elefan-grenoble/gestion-compte/pull/690)

Bugfix :
* Enlève la possibilité de se logguer avec le cookie pour accéder à un service externe (PR https://github.com/elefan-grenoble/gestion-compte/pull/668)
* Fix : seul les utilisateurs connectés peuvent accéder à self_registry (PR https://github.com/elefan-grenoble/gestion-compte/pull/693)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.41.3...v1.41.4

## 2022-12-26 (v1.41.3)

Amélioration :
* Admin > liste des membres : afficher les comptes ouvert par défaut (PR https://github.com/elefan-grenoble/gestion-compte/pull/680)
* Exemption : amélioration sur les couleurs (PR https://github.com/elefan-grenoble/gestion-compte/pull/677)
* Config : cleanup de l'utilisation du paramètre `main_color` (PR https://github.com/elefan-grenoble/gestion-compte/pull/679)

Bugfix :
* Fix : pouvoir (dé)geler son compte sur son profil (PR https://github.com/elefan-grenoble/gestion-compte/pull/676)
* Admin > membre : répare l'affichage des membres sans bénéficiaire (PR https://github.com/elefan-grenoble/gestion-compte/pull/683)
* Admin > liste des membres : répare l'ordre par e-mail (PR https://github.com/elefan-grenoble/gestion-compte/pull/682)
* Admin > gérer les créneaux : Fix du filtre par semaine (PR https://github.com/elefan-grenoble/gestion-compte/pull/687)
* Admin > gérer les créneaux : répare l'affichage du select dans la modale de créneau (PR https://github.com/elefan-grenoble/gestion-compte/pull/689)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.41.2...v1.41.3

## 2022-12-14 (v1.41.2)

Bugfix :
* Admin > gérer les créneaux : corrige une erreur sur le filtre par numéro de semaine (https://github.com/elefan-grenoble/gestion-compte/commit/a0c2accb385d57558f1387f2a35a6aa8060d5b88)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.41.1...v1.41.2

## 2022-12-14 (v1.41.1)

Amélioration :
* Admin > gérer les créneaux : afficher tous les créneaux générés (PR https://github.com/elefan-grenoble/gestion-compte/pull/671)

Bugfix :
* Fix sur la création de créneau (PR https://github.com/elefan-grenoble/gestion-compte/pull/675)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.41.0...v1.41.1

## 2022-12-12 (v1.41.0)

Amélioration :
* Admin > gérer les créneaux : utiliser des appels Ajax pour éviter de recharger la page (PR https://github.com/elefan-grenoble/gestion-compte/pull/674)
* Exemption de créneau : cleanup ; affichage admin ; affichage dashboard (PR https://github.com/elefan-grenoble/gestion-compte/pull/669)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.40.3...v1.41.0

## 2022-12-05 (v1.40.3)

Amélioration :
* Fix commands to use cycle abcd (PR https://github.com/elefan-grenoble/gestion-compte/pull/667)

Bugfix :
* Bug dans ShiftService (PR https://github.com/elefan-grenoble/gestion-compte/pull/665)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.40.2...v1.40.3

## 2022-11-29 (v1.40.2)

Bugfix :
* Corrige à nouveau un bug d'affichage du code du boîtier (https://github.com/elefan-grenoble/gestion-compte/commit/1d49e2b14b2c1e7365136544822d9735da794461)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.40.1...v1.40.2

## 2022-11-28 (v1.40.1)

Bugfix :
* Corrige un bug empêchant l'affichage du code du boîtier pendant un créneau (https://github.com/elefan-grenoble/gestion-compte/commit/3bf6249c170c5cd5b7791e8ed6df685b5e482ead)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.40.0...v1.40.1

## 2022-11-28 (v1.40.0)

Nouveauté :
* Implémentation de l'exemption de créneau (PR https://github.com/elefan-grenoble/gestion-compte/pull/659)
* Tests : ajout de la CI Github Actions (PR https://github.com/elefan-grenoble/gestion-compte/pull/661)

Amélioration :
* Ordonnancer l'affichage des créneaux des membres (PR https://github.com/elefan-grenoble/gestion-compte/pull/625)
* Avoir le cycle des utilisateurs qui suit les semaines ABCD (PR https://github.com/elefan-grenoble/gestion-compte/pull/664)

Bugfix :
* Fix : répare l'édition de bucket (PR https://github.com/elefan-grenoble/gestion-compte/pull/658)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.39.1...v1.40.0

## 2022-11-27 (v1.39.1)

Amélioration :
* Créneaux type : améliorations cosmétiques & d'URL (PR https://github.com/elefan-grenoble/gestion-compte/pull/627)
* Créneaux : amélioration UX sur le bouton supprimer (PR https://github.com/elefan-grenoble/gestion-compte/pull/650)
* Admin : homogénéiser l'ordre d'affichage des créneaux des bucket (PR https://github.com/elefan-grenoble/gestion-compte/pull/655)
* Profile : bouger la section "Action" plus haut (PR https://github.com/elefan-grenoble/gestion-compte/pull/584)
* BookingController : refactoring (PR https://github.com/elefan-grenoble/gestion-compte/pull/646)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.39.0...v1.39.1

## 2022-11-26 (v1.39.0)

Nouveauté :
* Début de la gestion de l'exemption de créneau (ajout des entités) (PR https://github.com/elefan-grenoble/gestion-compte/pull/580)

Amélioration :
* Améliore la gestion de l'autocompletion (PR https://github.com/elefan-grenoble/gestion-compte/pull/657)

Bugfix :
* Fix : coté admin, pouvoir réserver un créneau 'volant' (PR https://github.com/elefan-grenoble/gestion-compte/pull/652)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.38.2...v1.39.0

## 2022-11-25 (v1.38.2)

Bugfix :
* Répare les conflits dans le routing des urls `/membre` (MembershipController) (PR https://github.com/elefan-grenoble/gestion-compte/pull/649)
  * la route `member_show` a été renommé de `/member/{member_number}` à `/member/{member_number}/show`
  * sinon des routes comme `/member/office_tools` ou `/member/join` étaient considérés comme des member_show, et ca provoquait une erreur pour accéder à la page (dû à la PR #641)
* Répare l'envoi d'e-mails (PR https://github.com/elefan-grenoble/gestion-compte/pull/648)
  * dû à la PR #620, qui engendré le bug : on confondait le member_number avec le beneficiary_id
  * l'utilisateur pensait envoyer un e-mail à l'utilisateur avec le numéro de membre #123 mais il était en fait envoyé à l'utilisateur avec l'identifiant en base de donnée #123

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.38.1...v1.38.2

## 2022-11-23 (v1.38.1)

Nouveauté :
* Gel / Fermeture : indiquer dans la modale de confirmation les créneaux à venir du membre (PR https://github.com/elefan-grenoble/gestion-compte/pull/640)
* Ecran badgeuse : séparer les créneaux en cours des créneaux à venir (PR https://github.com/elefan-grenoble/gestion-compte/pull/638)

Amélioration :
* Gel / Fermeture : utiliser la méthode POST pour les formulaires (PR https://github.com/elefan-grenoble/gestion-compte/pull/641)
* Membres avec plusieurs bénéficiaires : afficher le bénéficiaire principal en premier (PR https://github.com/elefan-grenoble/gestion-compte/pull/639)
* Mini-ajustements sur l'affichage admin des membres si max_beneficiary = 1 (PR https://github.com/elefan-grenoble/gestion-compte/pull/636)
* Renommé l'url admin d'un membre : `/member/show/<id>` en `/member/<id>` (PR https://github.com/elefan-grenoble/gestion-compte/pull/641)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.38.0...v1.38.1

## 2022-11-20 (v1.38.0)

Nouveauté :
* Pouvoir séparer (détacher) un bénéficiaire d'un compte membre (PR https://github.com/elefan-grenoble/gestion-compte/pull/591)

Amélioration :
* Joindre deux comptes : rajout de vérifications (pour éviter de dépasser le nombre maximum de bénéficiaires par compte) (PR https://github.com/elefan-grenoble/gestion-compte/pull/622)
* Joindre deux comptes : améliore la sélection des membres (gestion de l'autocomplete) (PR https://github.com/elefan-grenoble/gestion-compte/pull/630)

Bugfix :
* Répare le bug sur la recherche de bénéficiaire via l'autocomplete (provoqué par la release précédente) (PR https://github.com/elefan-grenoble/gestion-compte/pull/633)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.37.9...v1.38.0

## 2022-11-19 (v1.37.9)

Nouveauté :
* Contenu dynamique : timestamps de création et d'édition + l'auteur (PR https://github.com/elefan-grenoble/gestion-compte/pull/624)

Amélioration :
* Homogéniser et généraliser l'affichage de "libre" : Gérer les créneaux, Semaine type, cardReader (PR https://github.com/elefan-grenoble/gestion-compte/pull/621)
* Homogéniser l'affichage des membres : Numéro de membre + Prénom + Nom de famille (complet ou 1è lettre) (PR https://github.com/elefan-grenoble/gestion-compte/pull/620)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.37.8...v1.37.9

## 2022-11-17 (v1.37.8)

Nouveauté :
* Afficher le nom des membres sur le planning (via le paramètre existant `display_name_shifters`) (PR #613)

Amélioration :
* permettre aux ROLE_USER_VIEWER de relancer les pré-adhésions (ils avaient déjà accès à la page, mais pas au bouton) (PR #617)
* Home : finir de généraliser le vouvoiement si plusieurs bénéficiaires (PR #626)

Bugfix :
* Erreur de config pour le paramètre `profile_display_task_list`
* Erreur de `createdAt` sur la page des pré-adhésions

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.37.7...v1.37.8

## 2022-11-15 (v1.37.7)

Améliorations :
* Home : élargir le container (PR https://github.com/elefan-grenoble/gestion-compte/pull/611)

Bugfix :
* Répare les droits d'accès au contenu dynamique (pour les ROLE_PROCESS_MANAGER) (PR #614)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.37.6...v1.37.7

## 2022-11-13 (v1.37.6)

Nouveauté :
* Pouvoir ajouter une description sur une formation (PR https://github.com/elefan-grenoble/gestion-compte/pull/601)
* Ajout d'un champ Beneficiary.created_at (PR https://github.com/elefan-grenoble/gestion-compte/pull/604)
* Ajout d'un champ Membership.created_at (PR https://github.com/elefan-grenoble/gestion-compte/pull/605)

Amélioration :
* Rendre le champ Membership.member_number unique (PR https://github.com/elefan-grenoble/gestion-compte/pull/606)
* Modèle de donnée : suite et fin du renommage de createdAt (PR https://github.com/elefan-grenoble/gestion-compte/pull/595)
* Petites améliorations sur les pages avec des listes : afficher le count, homogénéiser le style des tableaux (PR https://github.com/elefan-grenoble/gestion-compte/pull/596)
* Mise à jour du README (PR https://github.com/elefan-grenoble/gestion-compte/pull/598)

Bugfix :
* Liste des membres : répare le filtre par formation ou commission (PR https://github.com/elefan-grenoble/gestion-compte/pull/602)
* Liste des membres : si le compte est fermé, affiché un fond rouge par défaut (PR https://github.com/elefan-grenoble/gestion-compte/pull/603)
* Rôles : un SUPER_ADMIN doit pouvoir ajouter/retirer le rôle ADMIN (PR https://github.com/elefan-grenoble/gestion-compte/pull/610)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.37.5...v1.37.6

## 2022-11-07 (v1.37.5)

Nouveauté :
* Pouvoir ajouter une url sur un poste de bénévolat (PR https://github.com/elefan-grenoble/gestion-compte/pull/597)
* Stocker la date de fermeture d'un compte (et l'auteur de l'action) (PR https://github.com/elefan-grenoble/gestion-compte/pull/586)

Amélioration :
* Ajustements sur l'affichage des états d'un membre (∅ / ❄️ / ⚐) (PR https://github.com/elefan-grenoble/gestion-compte/pull/589)
* Home : généraliser le vouvoiement si plusieurs bénéficiaires (PR https://github.com/elefan-grenoble/gestion-compte/pull/599)
* Liste des membres : améliorer le fonctionnement pour les comptes avec plusieurs bénéficiaires (PR https://github.com/elefan-grenoble/gestion-compte/pull/590)
  * nouveau filtre par nombre de bénéficiaires
  * toujours afficher l'ensemble des bénéificiaires, même après filtre

Bugfix :
* Fix recipients array when null (PR https://github.com/elefan-grenoble/gestion-compte/pull/594)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.37.4...v1.37.5

## 2022-11-02 (v1.37.4)

Bugfix :
* Correction d'un bug dans l'affichage des créneaux (vue admin)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.37.3...v1.37.4

## 2022-11-02 (v1.37.3)

Nouveautés :
* Modèle de données : ajout du champ createdAt aux modèles Formation, Job, Shift, Commission et Event (https://github.com/elefan-grenoble/gestion-compte/pull/566)

Améliorations :
* Profile : enlever le bouton "Mon badge" (pour faire de la place ; il est toujours disponible dans "Gérer mon compte") (https://github.com/elefan-grenoble/gestion-compte/pull/576)
* Profile : pouvoir cacher le bouton "Tâches en cours" (utile seulement si il y a des commissions) (https://github.com/elefan-grenoble/gestion-compte/pull/575)
* Admin : remonter les boutons liés aux Membres et aux Créneaux & déplacer le bouton "Relances créneaux" vers la section Membres (https://github.com/elefan-grenoble/gestion-compte/pull/572)
* Amélioration des log de temps : stocker l'auteur, action de suppression seulement réservée aux SUPER_ADMIN (https://github.com/elefan-grenoble/gestion-compte/pull/570)
* Réécriture de bout de code de l'entité shift pour plus de simplicité (https://github.com/elefan-grenoble/gestion-compte/pull/577)
* Admin : améliorations de la performance pour la réservation de créneaux (https://github.com/elefan-grenoble/gestion-compte/pull/578)

Bugfix :
* Différentes corrections de bug liées aux créneaux : permettre aux utilisateurs non-bénéficiaires de faire certaines actions (https://github.com/elefan-grenoble/gestion-compte/pull/579)

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.37.2...v1.37.3

## 2022-10-31 (v1.37.2)

Bugfix :
* corrige des erreurs sur SwipeCardLog (apparues après la release v1.32.0)
 
<hr />

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.37.1...v1.37.2

## 2022-10-31 (v1.37.1)

Bugfix :
* corrige un bug sur l'autocomplete des bénéficiaires

<hr />

**Full Changelog**: https://github.com/elefan-grenoble/gestion-compte/compare/v1.37...v1.37.1

## 2022-10-30 (v1.37.0)

Nouveautés :
* Pouvoir échanger le bénéficiaire principal avec le bénéficiaire secondaire (PR https://github.com/elefan-grenoble/gestion-compte/pull/563)
* Profile : pouvoir afficher le compteur temps (nouveau paramètre `profile_display_time_log`) (PR https://github.com/elefan-grenoble/gestion-compte/pull/569)

Améliorations :
* Rôles : permettre à ROLE_USER_VIEWER d'accéder à la page Admin (PR https://github.com/elefan-grenoble/gestion-compte/pull/507)
* Admin : déplacer les boutons "Adhésion / Ré-adhésion" dans la page Admin (PR https://github.com/elefan-grenoble/gestion-compte/pull/507)
* SwipeCardLog : pouvoir les rattacher à SwipeCard (nouveau paramètre `swipe_card_logging_anonymous`) (PR https://github.com/elefan-grenoble/gestion-compte/pull/559)

Bugfix :
* Corrige l'envoi de mail depuis le formulaire de l'espace membre (PR https://github.com/elefan-grenoble/gestion-compte/pull/564)

<hr />

Changelog complet : https://github.com/elefan-grenoble/gestion-compte/compare/v1.36.3...v1.37.0

## 2022-10-25 (v1.36.3)

Nouveauté :
- pour chaque formation, afficher la liste des rôles associés (Issue https://github.com/elefan-grenoble/gestion-compte/issues/557 / PR https://github.com/elefan-grenoble/gestion-compte/pull/558)

<hr />

Changelog complet: https://github.com/elefan-grenoble/gestion-compte/compare/v1.36.2...v1.36.3

## 2022-10-21 (v1.36.2)

Nouveauté :
- Admin : page avec la liste des rôles (PR #504 / Issue #503)

Bugfix :
- Admin : permettre à un n'importe quel ROLE_ADMIN_PANEL d'accéder à l'admin (PR #550)

<hr />

Changelog complet : https://github.com/elefan-grenoble/gestion-compte/compare/v1.36.1...v1.36.2

## 2022-10-21 (v1.36.1)

Nouveauté :
- un ROLE_ADMIN peut maintenant ajouter (et retirer) des rôles enfants (PR #547 / Issue #511)
- dans la liste des postes de bénévolat, afficher pour chaque poste le nombre de créneaux correspondants (PR #545)

Améliorations :
- cleanup du controller et des templates pour les formations (PR #544)

## 2022-10-18 (v1.36.0)

Améliorations :
- permettre à un ROLE_ADMIN de créer un événement (PR #541)
  - note : c'était déjà possible mais seulement en connaissant l'url de création
- permettre à un ROLE_ADMIN de supprimer un événement (PR #542)
  - note : le bouton apparaissait pour les ROLE_ADMIN, mais ils n'avaient pas les droits

## 2022-10-18 (v1.35.5)

Améliorations :
- suppression des dépendances `components/jquery` & `evheniy/materialize-bundle` (on les appelle déjà dans le layout.html) (PR #543)
- mise à jour des dépendances & forcer PHP 7.3 dans le `composer.json` (PR #546)

## 2022-10-13 (v1.35.3)

Nouveauté
- nouveau paramètre `display_freeze_account_false_message` qui permet de définir un message à afficher lorsque `display_freeze_account=False` (Issue #516)

## 2022-10-12 (v1.35.2)

Améliorations :
- homogénéise les templates des "card" créneaux

Bugfix :
- corrige la langue d'affichage du jour de son créneau fixe (apparaissait en anglais dans son tableau de bord)
- corrige l'affichage du menu (`sidenav`) sur les petits écrans (le texte des boutons n'apparaissait pas)

## 2022-10-06 (v1.35.1)

Nouveauté :
- améliore l'affiche du header sur les écrans de taille moyenne (PR https://github.com/elefan-grenoble/gestion-compte/pull/517)

Bugfix :
- renommer les fichiers JS & CSS de materialize pour contourner le cache des navigateurs des utilisateurs (PR https://github.com/elefan-grenoble/gestion-compte/pull/529)
- répare le fonctionnement des collapsible "expendable" (PR https://github.com/elefan-grenoble/gestion-compte/pull/530)

## 2022-10-06 (v1.35.0)

#### Mise a jour de la liste d’émargement :
- La liste d’émargement est calculée qd le bouton est cliqué. Elle peut être générer plusieurs fois, et sera tjs faite sur l’information la plus récente ds la base de données. 
- Sur cette liste les comptes (membership ds le code) désactivés ne sont pas inscrits.
- Les membre avec <=-9h sont indiqués comme n’ayant pas le droit de voter.
- Les comptes qui ont fait une procuration sont indiqués comme tels (avec le nom de la personne ayant la procuration).
- Si un compte à donner une procuration à qq1, mais est <=-9, la procuration est dans la liste (à côté du nom de la personne porteuse de procuration), mais avec une indication disant que le vote est interdit.
- Si une personne porteuse d’une procuration est liées à un compte qui atteint les -9h entre la procuration et le jour J, la procuration sera dans la liste d’émargement et pourra pas voter pour elle-même, mais pourra voter pour la procuration.
- La mise en page à était revue pour être (un peu) plus claire. Les noms des bénéficiaires sont regroupé par première lettre de leur nom. Mais il reste des petits bug, i.e. s’il y a un changement de page et de lettre au même endroit, l’entête du tableau est indiqué deux fois :-/

#### Mise à jour du système de procuration :
- Il est impossible de faire une procuration entre bénéficiaires (beneficiary dans le code) d'un mm compte. Maintenant, le système l’interdit, mais il n'y a pas de message (les nom des autre bénéficiaires n’apparaissent pas dans la liste.
- Il est impossible de faire une procuration à un compte avec un compteur <=-9h mais cela redevient possible dès que les heures sont rattrapées. Par contre ,un compte ayant -9h peut donner une procuration (mais il faudra que les heures soit rattrapé avant le jour J, sinon le vote sera indiqué comme impossible)

#### Ce qui était déjà dans le code (et qui n’a pas changé) 
- Il ne peut avoir qu’une procuration par compte. Si qq1 tente de donner une procuration à un compte qui en a déjà une, un message d’erreur apparait.


## 2022-10-06 (v1.34.0)

pas mal de changement pour passer de la v0.100.2 à la v1.1.0 (Issue https://github.com/elefan-grenoble/gestion-compte/issues/468)

## 2022-09-24 (v1.33.3)

Nouveauté :
- donner d'avantage de responsabilités aux `ROLE_PROCESS_MANAGER`

Bugfix :
- Semaine type : comportement d'un bouton sur Firefox

## 2022-09-10 (v1.33.2)

Sur tout le site
- généralisation de l'usage des `title` sur les pages
- généralisation et harmonisation des `breadcrumbs`

Sur la page Admin > Semaine type
- améliorer l'intéraction avec la carte créneau (expliciter que la carte est cliquable)

## 2022-09-06 (v1.33.1)



## 2022-09-06 (v1.33.0)

Sur la page principale (fiche membre) :
- Renommé le bouton "Je réserve un créneau" en "Je réserve un créneau volant"
- Affichage de son/ses créneau(x) fixe
- Indiquer pour chaque créneau passé si il a été effectué ou pas

Sur les pages Admin > Fiche membre :

- Affichage du/des créneau(x) fixe
- Indiquer pour chaque créneau passé si il a été effectué ou pas
- Ajout d'un bouton pour "Valider le créneau"
- Réparé le bouton "Invalider le créneau"

Sur la page Admin > Gérer les créneaux :

- Affichage par défaut de seulement 1 semaine (pour accélérer le chargement)
- Filtres additionnels : par numéro de semaine, par type de créneau, par remplissage
- Suppression du bouton "Voir les booker"
- Lors de l'assignation à un créneau, ajout d'une icône pour indiquer si le membre est volant :airplane: ou a un compte gelé :snowflake:
- On ne peut plus assigner un membre à un créneau si son compte est suspendu/fermé

Sur la page Admin > Semaine type :

- Ajout de filtres par type de créneau, par semaine et par remplissage
- Ajout d'une icône pour les membres inscrits sur un créneau fixe alors qu'ils sont volants, ou que leur compte est gelé ou suspendu/fermé
- Ajout d'un lien direct vers la fiche membre des bénéficiaire sur les carte de créneaux fixe
- Note : pour éditer un créneau fixe, cliquer sur le titre de la carte
- Amélioration de la mise en page

Technico-technique :

-  Mise à jour du paquet de gestion des code bar (pour la page fiche membre)

## 2022-03-27 (v1.32.3)

* Fix shift alert when two jobs are at the same time
* Fix issue with reserved shift
* Add mailcatcher in docker-compose for dev purposes

## 2022-01-28 (v1.32.2)

Fix default value in SendShiftAlertsCommand

## 2022-01-23 (v1.32.1)

- fix missing brackets in a if else condition

## 2022-01-23 (v1.32.0)

- Corrections de bugs (création de créneaux, gestion des codes postaux, envoi de messages si 2 types différents de créneaux en parallèle ...)
- Autorisation du cumul de créneaux
- Amélioration l'affichage des formations
- Amélioration de la documentation
- Ajout d'une option pour gérer des adhésions sur l'année civile (et non plus seulement glissantes sur toute l'année)

## 2021-12-24 (v1.31.3)

- Ajout des créneaux fixes dans la semaine type
- Amélioration de l'affichage pour la participation à un créneau
- Affichage des semaines A/B/C/D

:warning: cette release contient le commit https://github.com/elefan-grenoble/gestion-compte/commit/f074ada813a7f3475db63b2ff2b21d8c9d2faff9, qui contient entre autre la migration `Version20211223205749`, qui supprime la table de jointure `period_position_period`, et vide la table `period_position`.

## 2021-12-08 (v1.31.2)

- Fix account creation
- Fix shift invalidation

## 2021-12-06 (v1.31.1)

Fix a typo on  the booking controler preventing admin to invalidate a shift.

## 2021-12-05 (v1.31.0)

Fix several typos
Improve fixe shifts
Add attribute flying for each beneficiary 

## 2021-09-25 (v1.30.6)



## 2021-09-18 (v1.30.5)



## 2021-09-18 (v1.30.4)



## 2021-09-18 (v1.30.3)

- Spécifier le nombre minimun de bénévoles sur un créneau (si ce nombre n'est pas atteint une alerte peut-être envoyée)
- Ajout de la possibilité de spécifier un contenu dynamique pour l'envoi d'une alerte
- Ajout d'un champ type dans les contenus dynamiques pour un affichage plus lisible 

## 2021-09-12 (v1.30.2)

Pourvoir faire des procurations anonyme et nominative.

## 2021-06-14 (v1.30.1)



## 2021-04-25 (v1.30)

Improve week A-B-C-D in shifts planning
Do not allow to book a shift if it overlaps with an existing booked one

## 2021-04-25 (v1.29.9)



## 2021-04-09 (v1.29.8)

- Ajout d'une commande pour anonymisée les données (utilisation en preprod)
- Ajout d'un paramètre pour rendre la réservation de créneau optionnelle
- Changement de la police par défault pour la version light

## 2021-04-04 (v1.29.7)

- Amélioraiton des créneaux fixes (avec fly_and_fixed) non attribués
- Ajout de l'année dans les notes des ambassadeurs

## 2021-03-10 (v1.29.6)

- autorise les descriptions de jobs vides
- corrige les compteurs de temps inférieur à -24h
- supprime dans le twig de la badgeuse la vérification des droits

## 2021-03-01 (v1.29.5)

#415 
- Ajout d'un filtre sur les compteurs dans la partie admin.
- Nouvelle partie pour les ambassadeurs 'Relances créneaux'

## 2021-02-27 (v1.29.4)

- Seuls les compteurs des membres sont loggués par la badgeuse
- Changement du logo ninga
- Ajout de la description d'un job

## 2021-02-23 (v1.29.3)

#413 Ajout de fonctionnalités sur la badgeuse (/cardReader)
Listing des créneaux de la journée

## 2021-02-22 (v1.29.2)

#412 Traduction d'invalid message de AutocompleteBeneficiaryType.php

## 2021-02-14 (v1.29.1)

#410 Add the possibility to do more shifts if some are available in the next following days

## 2020-12-13 (v1.29)

- #405 Rajout de plusieurs fonctionnalités pour modifier facilement un créneau existant
- #407 Restore missing label on form fields

## 2020-11-15 (v1.28.1)

- Restore support for PHP 7.3

## 2020-11-15 (v1.28)

- Correction sur la gestion des badges en tant qu'un USER_MANAGER
- Correction de fautes d'orthographe
- Gestion de valeurs plus élevées sur les numéros de membre
- Support de Composer 2
- Correction sur le tri des utilisateurs par username

## 2020-07-20 (v1.27)

- Ajout d'une commande permettant d'intégrer manuellement des paiements en provenance de HelloAsso

## 2020-06-19 (v1.26.1)

Corrige une régression introduite en 1.26, il est maintenant de nouveau possible de libérer des créneaux, autant en tant qu'admin ou utilisateur simple.

## 2020-06-03 (v1.26)

- Ajout de la gestion des créneaux fixes (reportés toutes les 4 semaines). Possibilité de désactiver la fonctionnalité via le paramètre : use_fly_and_fixed. #366 
- Ajout d'un tableau de suivi des pré-adhésions avec possibilité de renotifier #383 
- Mise à jour des dépendances

## 2020-06-01 (v1.25)

* Ajout de la possibilité de poster les alertes créneaux sur Mattermost
* Possibilité de surcharger les templates d'alertes via les contenus dynamiques


## 2020-03-29 (v1.24)

#376 Correction de la gestion des timezones pour la commande de mise à jour d'un boitier IglooHome

## 2020-03-23 (v1.23)

#375 Commande pour gérer automatiquement un boitier connecté Igloohome
#374 Consultation planning en mode connecté
#373 Divers corrections configs d'emails
#372 Correction affichage monnaie locale

## 2020-03-13 (v1.22)

Correction de l'adresse d'envoi des mail d'alerte de remplissage de créneaux

## 2020-03-10 (v1.21)

Mise à jour de la commande pour envoyer des alertes de remplissage des créneaux:
* envoi lorsque moins de 2 bénévoles sont inscrits sur un créneau
* ajout de la possibilité d'envoi d'alertes pour différents types de créneaux (ids des jobs séparés par des virgules)
* ajout d'un paramètre pour le ou les destinaires de l'alerte (emails séparés par des virgules)

## 2019-12-27 (v1.13)

- Ajout d'un title sur bouton supprimer bénéficiaire
![image](https://user-images.githubusercontent.com/675464/71067511-f3e4c300-2174-11ea-8858-d2498f29a229.png)
- Ajouter les commissions dans la recherche rapide admin
![image](https://user-images.githubusercontent.com/675464/71067656-373f3180-2175-11ea-8496-44303237e9a5.png)
- Ajouter l'index des contenus dynamiques dans la recherche rapide admin
- Ajouter le browser helloasso dans la recherche rapide admin
- Envoyer le mail de début de créneaux à tous les bénéficiaires
- Refonte de la gestions des membres dans une commission (et fix d'un bug comme quoi le référent reste référent même en quittant la commission)
![image](https://user-images.githubusercontent.com/675464/71067736-5b9b0e00-2175-11ea-9905-9441b7e60f8a.png)
![image](https://user-images.githubusercontent.com/675464/71067808-871df880-2175-11ea-9516-105e2c6473f4.png)
- Code boitier à clefs visible 1h avant le créneau et 2h après.
- Afficher les 3 dernier ancien code, au cas où
- Simplification du dépot de clef (plus de smartphone/lightphone)
- Ajouter la date effective de l'adhésion sur la liste des adhésions
![image](https://user-images.githubusercontent.com/675464/71067971-e67c0880-2175-11ea-97a2-ab7f094fe99a.png)
- Ajout d'un mail quand paiement hello asso reçu
- Possibilité d'adhérer en payant par helloasso
![image](https://user-images.githubusercontent.com/675464/71068097-3d81dd80-2176-11ea-93d2-895e19a9d294.png)
![image](https://user-images.githubusercontent.com/675464/71068188-7c179800-2176-11ea-9948-5a656d0433e1.png)
![image](https://user-images.githubusercontent.com/675464/71068205-876ac380-2176-11ea-955c-0ac8d8c78631.png)
![image](https://user-images.githubusercontent.com/675464/71068227-92bdef00-2176-11ea-99fd-0c42901a69d7.png)
- Possibilité de ré-adhérer sur helloasso avant la fin de son adhésion

## 2019-11-21 (v1.11)

#342 L'administration des codes ne pouvait se faire qu'avec le ROLE_SUPER_ADMIN. 

## 2019-11-05 (1.10)

#340 Ajout de logs sur la callback HelloAsso
#341 Vérouillage créneau

## 2019-10-21 (v1.9)



## 2019-09-08 (v1.8)

- Amélioration de la gestion des mails et des templates
- Quelques améliorations cosmétiques
- Correction de bugs diverses

## 2019-08-11 (v1.7)

#326 Autogestion des problèmes HelloAsso
#328 Ajout des nouveautés dans le mail de rappel de créneau

## 2019-08-06 (v1.6)

#155 Liste de dernières nouveautés

## 2019-06-15 (v1.5)

#314 Fix admin removal
#313 Cacher les jobs désactivés
#312 Correction envoi d'email
#311 Suppression utilisateur admin
#310 Réorganisation des boutons de la page d'accueil

## 2019-06-02 (v1.3)

#309 Correction fautes d'orthographes et suppression référence à l'éléfàn
#308 Datepickers: JS refactoring et correction bug Chromium
#307 Ne pas afficher le code barre du badge sur la page d'accueil

## 2019-06-01 (v1.2)

#306 Amélioration de l'organisation des menus pour éditer son profil
#305 Amélioration du libellé sur le menu pour geler son compte
#304 Ne pas supprimer les logs de temps lors de la suppression d'un bénéficiaire

## 2019-05-16 (v1.1)

Les membres peuvent maintenant voir leur numéro de membres sur leur page d'accueil.

![Capture d’écran du 2019-05-16 20-15-35](https://user-images.githubusercontent.com/10038524/57888556-c6c4e080-7832-11e9-9138-3980c6b4a96e.png)

## 2019-05-12 (v1.0)

Mise en place des versions de l'espace membre
