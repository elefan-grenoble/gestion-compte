# API

Une API JSON permet à des outils externes de lire les données de gestion-compte sans passer par la base de données.
Elle est préfixée par `/api/v1`.

## Authentification

L'API n'accepte qu'un jeton OAuth2 (`Authorization: Bearer <jeton>`), jamais le cookie de session. Sans jeton valide,
la réponse est `401`, au format du serveur OAuth2 (`{"error": "<code>", "error_description": "<texte>"}`) et non à celui
des autres erreurs.

Les droits sont ceux de l'utilisateur auquel le jeton est lié : un jeton d'un compte sans le rôle demandé par la route
obtient `403`, avec le code `forbidden`.

Le rôle ne suffit pas : le jeton doit aussi porter la **portée** de la route, demandée par l'outil quand il obtient le
jeton (paramètre `scope`, plusieurs portées séparées par des espaces). Chaque section indique la sienne. Sans elle, la
réponse est `403` `forbidden`.

L'espace membres sert aussi de serveur OAuth2 à d'autres services (wiki, messagerie...), qui reçoivent un jeton de portée
`oauth_login` à chaque connexion d'un membre : un tel jeton n'ouvre aucune route de cette API, quels que soient les rôles
du membre.

Un client OAuth n'obtient que les portées qui lui ont été attribuées (Administration, « Gestion des clients (Oauth) »,
champ « Portées autorisées »). Un client sans liste n'a que `oauth_login` : c'est le cas de tous les clients créés avant
cette API. Créez un client propre à chaque outil qui lit l'API, et ne lui attribuez que les portées dont il a besoin.
Le consentement d'un membre porte sur le client, pas sur la portée : c'est cette liste, et elle seule, qui empêche un
service déjà autorisé à connecter un membre de demander ensuite la portée d'une API.

Une demande de jeton pour une portée que le client n'a pas est refusée (`400`, `invalid_scope`), quel que soit le grant.
Sur la page d'autorisation (`/oauth/v2/auth`), le refus est renvoyé au client : le membre est redirigé vers l'URI de retour
du client avec `error=invalid_scope` et le `state` de la demande (dans la query pour le flux `code`, dans le fragment pour
le flux implicite). Si l'URI de retour n'est pas une de celles du client, il n'y a pas de redirection.
Une demande sans `scope` (grants `password` et `client_credentials`) reçoit les portées du client.

## Format

* Les dates sont au format ISO 8601, avec le fuseau horaire (`2031-03-10T09:00:00+01:00`). En entrée, les fractions de
  seconde (`2031-03-10T09:00:00.123Z`) sont acceptées.
* Les erreurs ont la forme `{"error": {"code": "<code>", "message": "<texte>"}}`. Le code est stable, le message est
  destiné au développeur. Les erreurs communes à toutes les routes : `403` `forbidden` (rôle manquant), `404` `not_found`
  (aucune route ne correspond au chemin, par exemple un identifiant mal formé), `405` `method_not_allowed` (méthode HTTP
  non acceptée par la route). Deux exceptions : le `401` (voir ci-dessus) et une erreur inattendue (`500`), dont le corps
  n'est pas garanti.
* Les listes sont paginées : `page` (1 par défaut) et `limit` (100 par défaut, 500 au maximum). La réponse contient
  `items`, `page`, `limit` et `total` (le nombre d'éléments de toute la sélection, pas seulement de la page).

## Créneaux

Rôle requis : `ROLE_SHIFT_MANAGER`. Portée du jeton : `api_shifts_read`.

### `GET /api/v1/shifts`

Les créneaux qui chevauchent une période, triés par date de début.

| Paramètre | Obligatoire | Description |
|---|---|---|
| `from`, `to` | oui | Bornes de la période, en date (`2031-03-10`) ou date-heure (`2031-03-10T09:00:00`, avec ou sans fuseau). Une date seule vaut minuit ; pour `to`, elle inclut la journée entière. Un créneau qui se termine exactement à `from`, ou commence exactement à `to`, n'est pas retourné. La période ne peut pas dépasser 31 jours. |
| `status` | non | `all` (défaut), `free` (créneaux sans bénéficiaire) ou `booked` |
| `job` | non | Identifiant d'un poste |
| `beneficiary` | non | Identifiant d'un bénéficiaire |
| `page`, `limit` | non | Pagination |

Exemple de réponse :

```json
{
  "items": [
    {
      "id": 8512,
      "start": "2031-03-10T09:00:00+01:00",
      "end": "2031-03-10T12:00:00+01:00",
      "job": {"id": 3, "name": "Caisse"},
      "formation": null,
      "shifter": {
        "id": 16,
        "memberNumber": 1234,
        "firstname": "Camille",
        "lastname": "DURAND"
      },
      "bookedAt": "2031-03-01T18:02:11+01:00",
      "wasCarriedOut": false,
      "locked": false,
      "fixed": false
    }
  ],
  "page": 1,
  "limit": 100,
  "total": 1
}
```

`shifter` et `bookedAt` valent `null` pour un créneau libre. Les coordonnées (email, téléphone, adresse) ne sont pas
exposées.

Erreurs `400` : `invalid_period` (dates absentes, invalides ou `from` ≥ `to`), `range_too_large` (plus de 31 jours),
`invalid_parameter` (`status`, `job`, `beneficiary`, `page` ou `limit` incorrect).

### `GET /api/v1/shifts/{id}`

Un créneau, au même format que ci-dessus. `{id}` est un entier positif de dix chiffres au plus.

`404` avec le code `shift_not_found` si aucun créneau ne porte cet identifiant. Un identifiant qui n'a pas ce format ne
correspond à aucune route : la réponse est le `404` `not_found` commun.

### `POST /api/v1/shifts/{id}/validate`

Rôle requis : `ROLE_SHIFT_MANAGER`, portée `api_shifts_write`. Enregistre que la personne inscrite au créneau était là ou non.

Corps JSON : `{"wasCarriedOut": true}` (vrai : présente ; faux : absente). Une absence peut toujours être enregistrée : gestion-compte ne distingue pas « absent » de « pas encore pointé » (les deux valent `wasCarriedOut: false`). Les écritures du journal de temps qui en
résultent sont celles de l'application (elles dépendent de la configuration de la coopérative, par exemple du lecteur
de cartes).

Réponse `200` : le créneau. Erreurs : `404` `shift_not_found`, `409` `no_shifter` (personne n'est inscrit),
`already_validated` (la présence est déjà validée), `422` `invalid_body`.
