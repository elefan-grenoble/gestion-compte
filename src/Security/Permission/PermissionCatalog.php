<?php

namespace App\Security\Permission;

/**
 * The permissions a formation can give, by category, and what the former roles give.
 *
 * A write permission includes its read permission ("view"). A permission with
 * a parent refines it: it is shown under it, but does not give it.
 *
 * The former roles (ROLE_ADMIN…) keep working wherever they are (on a
 * formation, on an account, sent by Keycloak): LEGACY_ROLES says which
 * permissions each one gives, so that nothing needs converting on update.
 */
final class PermissionCatalog
{
    public const CATEGORIES = [
        'admin' => 'Administration',
        'code' => 'Code du boîtier',
        'member' => 'Membres',
        'mail' => 'Mails',
        'shift' => 'Créneaux',
        'commission' => 'Commissions',
        'event' => 'Événements',
        'content' => 'Contenus',
        'finance' => 'Finances',
    ];

    public const PUBLIC = 'public';
    public const MEMBER = 'member';
    public const NOT_NEW = 'not_new';
    public const ON_SHIFT = 'on_shift';

    /**
     * The pseudo-formations: nobody gives them, an account is in one or not
     * (see PseudoFormations), and gets its permissions.
     */
    public const PSEUDO_FORMATIONS = [
        // anyone, even not logged in
        self::PUBLIC => ['label' => 'Public', 'permissions' => ['widget.view']],
        // every member, by default
        self::MEMBER => ['label' => 'Membre', 'permissions' => ['shift.own.free', 'period.view']],
        // a member without the status "nouveau" (Beneficiary::isNew())
        self::NOT_NEW => ['label' => 'Membre non nouveau', 'permissions' => []],
        // a member from 1 h before the start of their shift to 2 h after its end
        self::ON_SHIFT => ['label' => 'En créneau', 'permissions' => ['code.view']],
    ];

    /**
     * Former role => the permissions it gives, besides those of the roles it contains
     * (role_hierarchy in config/packages/security.yaml). ROLE_SUPER_ADMIN gives all.
     */
    public const LEGACY_ROLES = [
        'ROLE_ADMIN_PANEL' => [
            'admin.access',
        ],
        'ROLE_USER_VIEWER' => [
            'member.view',
            'member.timelog.view',
            'member.notes.edit',
            'member.create',
            'member.lateness.view',
        ],
        'ROLE_USER_MANAGER' => [
            'member.list',
            'member.export',
            'member.edit',
            'member.status.edit',
            'member.exemption.edit',
            'member.badge.edit',
            'member.registration.edit',
            'member.followup.view',
            'member.notes.delete',
            'formation.assign',
            'mail.send',
            'mail.history.view',
        ],
        'ROLE_SHIFT_MANAGER' => [
            'shift.admin.view',
            'shift.edit',
            'shift.book.edit',
            'shift.freelog.view',
            'period.edit',
            'member.timelog.edit',
        ],
        'ROLE_FINANCE_MANAGER' => [
            'helloasso.edit',
            'registration.edit',
        ],
        'ROLE_PROCESS_MANAGER' => [
            'event.edit',
            'content.edit',
            'process_update.edit',
            'opening_hours.kind.edit',
            'mail.template.view',
            'mail.template.create',
        ],
        'ROLE_ADMIN' => [
            'permission.view',
            'formation.edit',
            'member.impersonate',
            'member.history.view',
            'code.edit',
            'mail.template.edit',
            'shift.delete',
            'period.delete',
            'period.generate',
            'job.edit',
            'exemption_reason.edit',
            'commission.edit',
            'event.delete',
            'opening_hours.edit',
            'social_network.edit',
            'member.notes.others.edit',
            'member.badge.delete',
        ],
    ];

    /** @var null|array<string, Permission> */
    private static ?array $permissions = null;

    /**
     * @return array<string, Permission> by code, in the order of the catalog
     */
    public static function all(): array
    {
        if (null === self::$permissions) {
            self::$permissions = [];
            foreach (self::define() as $permission) {
                self::$permissions[$permission->getCode()] = $permission;
            }
        }

        return self::$permissions;
    }

    public static function has(string $code): bool
    {
        return isset(self::all()[$code]);
    }

    public static function get(string $code): Permission
    {
        if (!self::has($code)) {
            throw new \InvalidArgumentException(sprintf('Unknown permission "%s".', $code));
        }

        return self::all()[$code];
    }

    /**
     * @return array<string, array<string, Permission>> category label => permissions by code
     */
    public static function byCategory(): array
    {
        $categories = [];
        foreach (self::CATEGORIES as $category => $label) {
            $categories[$label] = array_filter(self::all(), static function (Permission $permission) use ($category): bool {
                return $permission->getCategory() === $category;
            });
        }

        return $categories;
    }

    /**
     * @return Permission[]
     */
    private static function define(): array
    {
        return [
            // Administration
            new Permission('admin.access', 'admin', 'Accéder au panneau d\'administration', 'Ouvrir la page Administration.'),
            new Permission('permission.view', 'admin', 'Voir les permissions', 'Voir cette liste : qui a chaque permission, et par quelles formations.'),
            new Permission('formation.view', 'admin', 'Voir les formations', 'Voir la liste des formations et le nombre de membres de chacune.'),
            new Permission('formation.edit', 'admin', 'Modifier les formations', 'Créer et modifier les formations.', null, 'formation.view'),
            new Permission('formation.assign', 'admin', 'Donner une formation à un membre', 'Ajouter ou retirer les formations d\'un membre, depuis sa fiche.'),
            new Permission('member.impersonate', 'admin', 'Se connecter en tant qu\'un membre', 'Naviguer avec le compte d\'un membre, pour voir ce qu\'il voit.'),

            // Code du boîtier
            new Permission('code.view', 'code', 'Voir le code', 'Voir le code actuel du boîtier et les anciens codes.'),
            new Permission('code.edit', 'code', 'Changer le code', 'Enregistrer un nouveau code, fermer ou rouvrir un code.', null, 'code.view'),

            // Membres
            new Permission('member.list', 'member', 'Voir la liste des membres', 'Chercher des membres avec les filtres.'),
            new Permission('member.export', 'member', 'Exporter la liste des membres', 'Télécharger la liste filtrée en CSV.', 'member.list'),
            new Permission('member.view', 'member', 'Voir les fiches membres', 'Ouvrir la fiche de n\'importe quel membre.'),
            new Permission('member.edit', 'member', 'Modifier les fiches membres', 'Modifier les bénéficiaires et leurs coordonnées.', 'member.view', 'member.view'),
            new Permission('member.timelog.view', 'member', 'Voir le compteur', 'Voir le détail du compteur de temps d\'un membre.', 'member.view'),
            new Permission('member.timelog.edit', 'member', 'Modifier le compteur', 'Ajouter du temps au compteur d\'un membre.', 'member.view', 'member.timelog.view'),
            new Permission('member.history.view', 'member', 'Voir l\'historique', 'Voir l\'historique des créneaux et des désinscriptions d\'un membre.', 'member.view'),
            new Permission('member.notes.view', 'member', 'Voir les notes', 'Lire les notes laissées sur la fiche d\'un membre.', 'member.view'),
            new Permission('member.notes.edit', 'member', 'Écrire des notes', 'Ajouter des notes et y répondre.', 'member.view', 'member.notes.view'),
            new Permission('member.notes.others.edit', 'member', 'Modifier les notes des autres', 'Modifier une note écrite par un autre membre.', 'member.notes.edit'),
            new Permission('member.notes.delete', 'member', 'Supprimer des notes', 'Supprimer une note écrite par un autre membre.', 'member.notes.edit'),
            new Permission('member.status.edit', 'member', 'Changer le statut', 'Geler, fermer ou rouvrir un compte, passer en volant ou en fixe.', 'member.view'),
            new Permission('member.exemption.edit', 'member', 'Gérer les exemptions', 'Exempter un membre de créneaux pour une période.', 'member.view'),
            new Permission('member.badge.edit', 'member', 'Gérer les badges', 'Associer, activer ou désactiver les badges d\'un membre.', 'member.view'),
            new Permission('member.badge.delete', 'member', 'Supprimer des badges', 'Supprimer le badge d\'un membre.', 'member.badge.edit'),
            new Permission('member.registration.edit', 'member', 'Enregistrer une adhésion', 'Enregistrer une adhésion ou une réadhésion sur la fiche d\'un membre.', 'member.view'),
            new Permission('member.create', 'member', 'Inscrire un membre', 'Pré-inscrire une personne et créer son adhésion.'),
            new Permission('member.lateness.view', 'member', 'Voir les retards', 'Listes des membres sans adhésion ou en retard d\'adhésion.'),
            new Permission('member.followup.view', 'member', 'Suivre les compteurs', 'Listes des membres à relancer : compteur, fixes sans poste.'),

            // Mails
            new Permission('mail.send', 'mail', 'Envoyer un mail', 'Écrire aux membres choisis avec les filtres, à un membre ou aux inscrits d\'un créneau.'),
            new Permission('mail.history.view', 'mail', 'Voir l\'historique des mails', 'Voir les mails envoyés et à qui.'),
            new Permission('mail.template.view', 'mail', 'Voir les modèles de mails', 'Voir les modèles proposés à l\'écriture d\'un mail.'),
            new Permission('mail.template.create', 'mail', 'Créer des modèles de mails', 'Ajouter un modèle de mail.', null, 'mail.template.view'),
            new Permission('mail.template.edit', 'mail', 'Modifier les modèles de mails', 'Modifier les modèles de mails existants.', null, 'mail.template.view'),

            // Créneaux
            new Permission('shift.admin.view', 'shift', 'Voir la gestion des créneaux', 'Ouvrir le planning de gestion des créneaux.'),
            new Permission('shift.edit', 'shift', 'Modifier les créneaux', 'Créer, modifier, verrouiller ou déverrouiller des créneaux.', null, 'shift.admin.view'),
            new Permission('shift.delete', 'shift', 'Supprimer des créneaux', 'Supprimer un créneau.', 'shift.edit'),
            new Permission('shift.book.edit', 'shift', 'Inscrire et désinscrire des membres', 'Inscrire ou désinscrire un membre de n\'importe quel créneau, valider un créneau effectué.', null, 'shift.admin.view'),
            new Permission('shift.freelog.view', 'shift', 'Voir les désinscriptions', 'Historique des désinscriptions des créneaux et des postes fixes.'),
            new Permission('shift.own.free', 'shift', 'Annuler son créneau', 'Se désinscrire d\'un créneau qu\'on a réservé, avant son début, en respectant le délai minimum.'),
            new Permission('shift.own.free_anytime', 'shift', 'Annuler son créneau sans délai', 'Se désinscrire de son créneau même sous le délai minimum.', 'shift.own.free', 'shift.own.free'),
            new Permission('period.view', 'shift', 'Voir la semaine type', 'Voir la semaine type et ses postes fixes.'),
            new Permission('period.edit', 'shift', 'Modifier la semaine type', 'Modifier la semaine type, réserver ou libérer des postes fixes.', null, 'period.view'),
            new Permission('period.delete', 'shift', 'Supprimer dans la semaine type', 'Supprimer un créneau type ou l\'un de ses postes.', 'period.edit'),
            new Permission('period.generate', 'shift', 'Générer les créneaux', 'Générer les créneaux à partir de la semaine type, copier une semaine type.', 'period.edit'),
            new Permission('job.edit', 'shift', 'Gérer les postes', 'Créer et modifier les postes des créneaux.'),
            new Permission('exemption_reason.edit', 'shift', 'Gérer les motifs d\'exemption', 'Créer et modifier les motifs d\'exemption de créneaux.'),

            // Commissions
            new Permission('commission.view', 'commission', 'Voir les commissions', 'Voir la liste des commissions.'),
            new Permission('commission.edit', 'commission', 'Modifier les commissions', 'Modifier les commissions et leurs tâches (le responsable d\'une commission peut toujours modifier la sienne).', null, 'commission.view'),
            new Permission('commission.members.edit', 'commission', 'Gérer les membres des commissions', 'Ajouter ou retirer des membres de n\'importe quelle commission (le responsable le peut toujours pour la sienne).', 'commission.edit'),

            // Événements
            new Permission('event.view', 'event', 'Voir la gestion des événements', 'Voir les événements, leurs signatures et procurations.'),
            new Permission('event.edit', 'event', 'Modifier les événements', 'Créer et modifier les événements et leurs types.', null, 'event.view'),
            new Permission('event.delete', 'event', 'Supprimer des événements', 'Supprimer un événement ou un type d\'événement.', 'event.edit'),
            new Permission('event.proxy.edit', 'event', 'Modifier les procurations', 'Modifier ou supprimer la procuration d\'un membre.', 'event.edit'),

            // Contenus
            new Permission('content.edit', 'content', 'Changer les contenus', 'Modifier les textes de l\'application (contenus dynamiques).'),
            new Permission('process_update.edit', 'content', 'Publier des annonces', 'Publier et modifier les annonces de procédures.'),
            new Permission('opening_hours.edit', 'content', 'Gérer les horaires', 'Modifier les horaires d\'ouverture et les fermetures exceptionnelles.'),
            new Permission('opening_hours.kind.edit', 'content', 'Gérer les types d\'horaires', 'Créer et modifier les types d\'horaires d\'ouverture.'),
            new Permission('social_network.edit', 'content', 'Gérer les réseaux sociaux', 'Modifier les liens vers les réseaux sociaux.'),
            new Permission('widget.view', 'content', 'Voir les widgets', 'Horaires, événements, créneaux et fermetures, à intégrer sur un autre site.'),

            // Finances
            new Permission('helloasso.view', 'finance', 'Voir les paiements HelloAsso', 'Voir les paiements reçus par HelloAsso.'),
            new Permission('helloasso.edit', 'finance', 'Gérer les paiements HelloAsso', 'Ajouter un paiement à la main, modifier un paiement.', null, 'helloasso.view'),
            new Permission('registration.view', 'finance', 'Voir les adhésions', 'Voir la liste des adhésions enregistrées.'),
            new Permission('registration.edit', 'finance', 'Modifier les adhésions', 'Modifier une adhésion enregistrée.', null, 'registration.view'),
        ];
    }
}
