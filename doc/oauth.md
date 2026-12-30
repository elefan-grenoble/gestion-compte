# Connecter un outil à l'espace membre (OAuth2)

L'espace membre sert de serveur OAuth2 : un outil (wiki, messagerie, tableau de bord...) peut lui déléguer la connexion de
ses utilisateurs. L'outil a besoin d'un **client OAuth** (identifiant et secret) et de trois adresses.

| Adresse | Rôle |
|---|---|
| `/oauth/v2/auth` | Page d'autorisation, ouverte par le navigateur du membre |
| `/oauth/v2/token` | Échange du code contre un jeton (grants `authorization_code` et `refresh_token`) |
| `/api/oauth/userinfo` | Identité du membre connecté, lue par l'outil avec le jeton (`Authorization: Bearer <jeton>`) |

## Créer le client

Dans l'administration de l'espace membre :

1. **Services** (`/services/new`) : créer le service qui représente l'outil (nom, nom court, adresse web). La page
   d'autorisation affiche son nom au membre.
2. **Gestion des clients (Oauth)** (`/admin/clients/new`) : créer le client, rattaché à ce service, avec l'adresse de
   retour de l'outil (« return url(s) ») et les grants `authorization_code` et `refresh_token`.
3. La liste des clients affiche l'identifiant (« public ») et le secret à recopier dans la configuration de l'outil.

## Identité du membre

`GET /api/oauth/userinfo` répond dans la forme qu'attendent les clients OpenID Connect :

```json
{
  "sub": "42",
  "email": "camille@example.org",
  "preferred_username": "camille",
  "name": "Camille DURAND",
  "roles": ["ROLE_USER_VIEWER", "ROLE_USER"]
}
```

* `sub` : identifiant stable du compte (il ne change pas si le membre change d'email ou de nom d'utilisateur).
* `roles` : les rôles du compte dans l'espace membre. L'outil peut s'en servir pour réserver son accès, par exemple au
  bureau.

Pour un compte désactivé ou une adhésion retirée, la réponse est `403` (`{"error": "access_denied", …}`) : l'outil refuse
la connexion.

`/api/oauth/userinfo` est la route à utiliser pour tout nouvel outil. Les routes plus anciennes restent pour les outils
déjà branchés, chacune dans la forme de son outil : `/api/oauth/user` (email et nom d'utilisateur),
`/api/oauth/nextcloud_user` (Nextcloud) et `/api/v4/user` (GitLab, Mattermost). Elles répondent `200` avec
`{"user": false}` pour un compte désactivé ou retiré.
