<?php

namespace App\Mail;

/**
 * Every mail the application sends by itself, for the admin page "Mails
 * automatiques" and for AutomaticMailer, which sends them.
 *
 * A new mail template under templates/emails/ must be described here:
 * AutomaticMailCatalogTest fails otherwise. The subjects are copied from the
 * code that sends the mail (see AutomaticMail::getSentBy()): keep them in step.
 */
class AutomaticMailCatalog
{
    public const CATEGORY_ACCOUNT = 'Compte';
    public const CATEGORY_MEMBERSHIP = 'Adhésion';
    public const CATEGORY_SHIFT = 'Créneaux';
    public const CATEGORY_CYCLE = 'Cycle de bénévolat';
    public const CATEGORY_KEY_BOX = 'Boîtier à clés';
    public const CATEGORY_EVENT = 'Événements';
    public const CATEGORY_TEAM = 'Alertes pour l\'équipe';

    /** Order of the categories in the admin. */
    public const CATEGORIES = [
        self::CATEGORY_ACCOUNT,
        self::CATEGORY_MEMBERSHIP,
        self::CATEGORY_SHIFT,
        self::CATEGORY_CYCLE,
        self::CATEGORY_KEY_BOX,
        self::CATEGORY_EVENT,
        self::CATEGORY_TEAM,
    ];

    /** @var null|array<string, AutomaticMail> */
    private $mails;

    /**
     * @return array<string, AutomaticMail> indexed by code
     */
    public function all(): array
    {
        if (null === $this->mails) {
            $this->mails = [];
            foreach ($this->describe() as $mail) {
                if (isset($this->mails[$mail->getCode()])) {
                    throw new \LogicException(sprintf('The automatic mail "%s" is described twice.', $mail->getCode()));
                }
                $this->mails[$mail->getCode()] = $mail;
            }
        }

        return $this->mails;
    }

    public function find(string $code): ?AutomaticMail
    {
        return $this->all()[$code] ?? null;
    }

    /**
     * @return array<string, AutomaticMail[]> category => mails, in the order of CATEGORIES
     */
    public function byCategory(): array
    {
        $byCategory = array_fill_keys(self::CATEGORIES, []);
        foreach ($this->all() as $mail) {
            $byCategory[$mail->getCategory()][] = $mail;
        }

        return array_filter($byCategory);
    }

    /**
     * @return AutomaticMail[]
     */
    private function describe(): array
    {
        $listener = 'App\EventListener\EmailingEventListener::';

        return [
            // ---- Compte ----------------------------------------------------
            new AutomaticMail(
                'welcome',
                'Bienvenue et validation du compte',
                self::CATEGORY_ACCOUNT,
                'À la création du compte d\'un membre : le lien permet de valider l\'adresse et de choisir un mot de passe.',
                'Membre',
                AutomaticMail::SENDER_MEMBER,
                'Bienvenue à « nom du projet »',
                'emails/welcome.html.twig',
                ['user' => 'Le compte du membre', 'dynamicContent' => 'Texte du contenu WELCOME_EMAIL', 'login_url' => 'Lien de validation du compte'],
                'WELCOME_EMAIL',
                'App\Service\MailerService::sendConfirmationEmailMessage',
                true
            ),
            new AutomaticMail(
                'password-reset',
                'Mot de passe oublié',
                self::CATEGORY_ACCOUNT,
                'Quand un membre demande à réinitialiser son mot de passe depuis la page de connexion.',
                'Membre',
                AutomaticMail::SENDER_MEMBER,
                'Réinitialisation de ton mot de passe',
                'emails/forgot.html.twig',
                ['user' => 'Le compte du membre', 'confirmationUrl' => 'Lien pour choisir un nouveau mot de passe'],
                null,
                'App\Service\MailerService::sendResettingEmailMessage',
                true
            ),
            new AutomaticMail(
                'beneficiary-added',
                'Bénéficiaire ajouté au compte',
                self::CATEGORY_ACCOUNT,
                'Quand un bénéficiaire est ajouté à un compte existant.',
                'Titulaire du compte',
                AutomaticMail::SENDER_MEMBER,
                '« prénom du bénéficiaire » a été ajouté à ton compte « nom du projet »',
                'emails/new_beneficiary.html.twig',
                ['owner' => 'Le titulaire du compte', 'beneficiary' => 'Le bénéficiaire ajouté'],
                null,
                $listener . 'onBeneficiaryAdd'
            ),

            // ---- Adhésion ----------------------------------------------------
            new AutomaticMail(
                'pre-membership-invite',
                'Invitation à finir son inscription',
                self::CATEGORY_MEMBERSHIP,
                'Après une pré-inscription (adresse mail saisie à l\'accueil) : le lien mène au formulaire d\'adhésion.',
                'Personne pré-inscrite',
                AutomaticMail::SENDER_MEMBER,
                'Bienvenue à « nom du projet », tu te présentes ?',
                'emails/needInfo.html.twig',
                ['register_url' => 'Lien vers le formulaire d\'adhésion', 'dynamicContent' => 'Texte du contenu PRE_MEMBERSHIP_EMAIL'],
                'PRE_MEMBERSHIP_EMAIL',
                $listener . 'onAnonymousBeneficiaryCreated'
            ),
            new AutomaticMail(
                'pre-membership-recall',
                'Relance de pré-inscription',
                self::CATEGORY_MEMBERSHIP,
                'Quand un administrateur relance une personne pré-inscrite qui n\'a pas fini son inscription.',
                'Personne pré-inscrite',
                AutomaticMail::SENDER_MEMBER,
                'Bienvenue à « nom du projet », souhaites-tu te présenter ?',
                'emails/needInfoRecall.html.twig',
                ['register_url' => 'Lien vers le formulaire d\'adhésion', 'dynamicContent' => 'Texte du contenu PRE_MEMBERSHIP_EMAIL', 'rdate' => 'Date de la pré-inscription'],
                'PRE_MEMBERSHIP_EMAIL',
                $listener . 'onAnonymousBeneficiaryRecall'
            ),
            new AutomaticMail(
                'registration-helloasso',
                'Adhésion HelloAsso reçue',
                self::CATEGORY_MEMBERSHIP,
                'Après le paiement d\'une première adhésion sur HelloAsso.',
                'Membre',
                AutomaticMail::SENDER_TRANSACTIONAL,
                '[ESPACE MEMBRES] Adhésion helloasso bien reçue !',
                'emails/registration.html.twig',
                ['beneficiary' => 'Le membre', 'payment' => 'Le paiement HelloAsso'],
                null,
                $listener . 'onHelloassoRegistrationSuccess'
            ),
            new AutomaticMail(
                'reregistration-helloasso',
                'Ré-adhésion HelloAsso reçue',
                self::CATEGORY_MEMBERSHIP,
                'Après le paiement d\'une ré-adhésion sur HelloAsso.',
                'Membre',
                AutomaticMail::SENDER_MEMBER,
                '[ESPACE MEMBRES] Re-adhésion helloasso bien reçue !',
                'emails/reregistration.html.twig',
                ['beneficiary' => 'Le membre', 'payment' => 'Le paiement HelloAsso'],
                null,
                $listener . 'onHelloassoRegistrationSuccess'
            ),
            new AutomaticMail(
                'reregistration-too-early',
                'Ré-adhésion trop tôt',
                self::CATEGORY_MEMBERSHIP,
                'Quand un membre paie une ré-adhésion sur HelloAsso alors que son adhésion court encore trop longtemps.',
                'Membre',
                AutomaticMail::SENDER_MEMBER,
                '[ESPACE MEMBRES] Oups ! il et trop tôt pour ré-adhérer !',
                'emails/too_early_registration.html.twig',
                ['beneficiary' => 'Le membre', 'payment' => 'Le paiement HelloAsso', 'membershipExpiration' => 'Date de fin de l\'adhésion en cours'],
                null,
                $listener . 'onHelloassoTooEarly'
            ),
            new AutomaticMail(
                'helloasso-unknown-payer',
                'Paiement HelloAsso d\'une personne inconnue',
                self::CATEGORY_MEMBERSHIP,
                'Quand un paiement HelloAsso arrive avec une adresse mail qu\'aucun compte ne connaît : le lien permet de rattacher le paiement.',
                'Personne qui a payé',
                AutomaticMail::SENDER_MEMBER,
                'Merci « prénom », mais qui es-tu ?',
                'emails/helloasso_wrong_email.html.twig',
                ['firstname' => 'Prénom saisi sur HelloAsso', 'email' => 'Adresse saisie sur HelloAsso', 'project_name' => 'Nom du projet', 'url' => 'Lien pour rattacher le paiement'],
                null,
                'App\EventListener\HelloassoEventListener::onPaymentAfterSave',
                true
            ),
            new AutomaticMail(
                'beneficiary-no-longer-new',
                'Fin du statut « nouveau »',
                self::CATEGORY_MEMBERSHIP,
                'Quand un membre perd le statut « nouveau » : assez d\'ancienneté et de créneaux faits (commande planifiée app:user:no_longer_new, une seule fois par membre).',
                'Membre',
                AutomaticMail::SENDER_MEMBER,
                '',
                'emails/beneficiary_no_longer_new.html.twig',
                ['beneficiary' => 'Le membre', 'home_url' => 'Lien vers l\'espace membre'],
                null,
                'App\Command\NoLongerNewCommand::execute',
                false,
                false
            ),

            // ---- Créneaux ----------------------------------------------------
            new AutomaticMail(
                'shift-booked',
                'Réservation de créneau confirmée',
                self::CATEGORY_SHIFT,
                'Quand un membre réserve un créneau (ou qu\'un administrateur le réserve pour lui).',
                'Membre',
                AutomaticMail::SENDER_SHIFT,
                '[ESPACE MEMBRES] Réservation de ton créneau confirmée',
                'emails/shift_booked_confirmation.html.twig',
                ['shift' => 'Le créneau', 'home_url' => 'Lien vers l\'espace membre'],
                null,
                $listener . 'onShiftBooked'
            ),
            new AutomaticMail(
                'shift-booked-copy',
                'Copie de réservation pour l\'équipe',
                self::CATEGORY_SHIFT,
                'À chaque réservation de créneau, si SEND_EMAIL_COPY_TO_ADMIN_FOR_BOOKED_SHIFT n\'est pas à false. Répondre écrit au membre.',
                'Adresse des créneaux',
                AutomaticMail::SENDER_SHIFT,
                '[ESPACE MEMBRES] BOOKING',
                'emails/shift_booked_archive.html.twig',
                ['shift' => 'Le créneau réservé'],
                null,
                $listener . 'onShiftBooked'
            ),
            new AutomaticMail(
                'shift-reminder',
                'Rappel de créneau',
                self::CATEGORY_SHIFT,
                'Avant le créneau d\'un membre, par la commande planifiée app:shift:reminder (2 jours avant dans la crontab par défaut).',
                'Membre',
                AutomaticMail::SENDER_SHIFT,
                '[ESPACE MEMBRES] Ton créneau',
                'emails/shift_reminder.html.twig',
                ['shift' => 'Le créneau', 'dynamicContent' => 'Texte du contenu SHIFT_REMINDER_EMAIL', 'home_url' => 'Lien vers l\'espace membre'],
                'SHIFT_REMINDER_EMAIL',
                $listener . 'onShiftReminder'
            ),
            new AutomaticMail(
                'shift-freed',
                'Créneau libéré',
                self::CATEGORY_SHIFT,
                'Quand le créneau d\'un membre est libéré, par lui-même ou par un administrateur.',
                'Membre',
                AutomaticMail::SENDER_SHIFT,
                '[ESPACE MEMBRES] Créneau libéré',
                'emails/shift_freed.html.twig',
                ['shift' => 'Le créneau', 'beneficiary' => 'Le membre'],
                null,
                $listener . 'onShiftFreed'
            ),
            new AutomaticMail(
                'shift-deleted',
                'Créneau supprimé',
                self::CATEGORY_SHIFT,
                'Quand un administrateur supprime un créneau réservé par un membre, ou quand la commande app:shift:reconcile-week-cycle remplace un créneau généré avec la mauvaise semaine du cycle (sauf avec --no-mail).',
                'Membre',
                AutomaticMail::SENDER_SHIFT,
                '[ESPACE MEMBRES] Créneau supprimé',
                'emails/shift_deleted.html.twig',
                ['shift' => 'Le créneau', 'beneficiary' => 'Le membre'],
                null,
                $listener . 'onShiftDeleted'
            ),
            new AutomaticMail(
                'shift-reserved-back',
                'Créneau réservé pour le membre habituel',
                self::CATEGORY_SHIFT,
                'Quand les créneaux sont générés et que RESERVE_NEW_SHIFT_TO_PRIOR_SHIFTER est activé : le membre qui avait ce créneau au cycle précédent peut l\'accepter ou le refuser.',
                'Membre',
                AutomaticMail::SENDER_SHIFT,
                '[ESPACE MEMBRES] Reprends ton créneau du « date » dans « n » jours',
                'emails/shift_reserved.html.twig',
                ['shift' => 'Le nouveau créneau', 'oldshift' => 'Le créneau du cycle précédent', 'days' => 'Nombre de jours avant le créneau', 'reserve_new_shift_to_prior_shifter_delay' => 'Délai pour répondre', 'accept_url' => 'Lien pour accepter', 'reject_url' => 'Lien pour refuser'],
                null,
                $listener . 'onShiftReserved'
            ),
            new AutomaticMail(
                'coshifter-message',
                'Message aux co-équipiers',
                self::CATEGORY_SHIFT,
                'Quand un membre écrit aux autres membres de son créneau depuis la page du créneau. Répondre écrit à l\'auteur.',
                'Membres du créneau (sauf l\'expéditeur)',
                AutomaticMail::SENDER_TRANSACTIONAL,
                '[ESPACE MEMBRES] Un message de « prénom » « initiale du nom »',
                'emails/coshifter_message.html.twig',
                ['message' => 'Le message écrit par le membre', 'from' => 'Le membre qui écrit', 'firstnames' => 'Prénoms des destinataires', 'shift' => 'Le créneau'],
                null,
                'App\Controller\ShiftController::contactFormAction'
            ),

            // ---- Cycle de bénévolat --------------------------------------
            new AutomaticMail(
                'cycle-start',
                'Début de cycle',
                self::CATEGORY_CYCLE,
                'Au début du cycle d\'un membre (commande planifiée app:user:cycle_start), s\'il n\'a pas encore réservé assez de créneaux et que son compte n\'est pas gelé.',
                'Bénéficiaires du compte',
                AutomaticMail::SENDER_SHIFT,
                '[ESPACE MEMBRES] Début de ton cycle, réserve tes créneaux',
                'emails/cycle_start.html.twig',
                ['beneficiary' => 'Le bénéficiaire', 'home_url' => 'Lien vers l\'espace membre'],
                null,
                $listener . 'onMemberCycleStart'
            ),
            new AutomaticMail(
                'cycle-half',
                'Milieu de cycle',
                self::CATEGORY_CYCLE,
                'Au milieu du cycle d\'un membre, par la commande app:user:cycle_half (si elle est planifiée), s\'il n\'a pas encore réservé assez de créneaux.',
                'Titulaire du compte',
                AutomaticMail::SENDER_SHIFT,
                '[ESPACE MEMBRES] déjà la moitié de ton cycle, un tour sur ton espace membre ?',
                'emails/cycle_half.html.twig',
                ['membership' => 'Le compte', 'home_url' => 'Lien vers l\'espace membre'],
                null,
                $listener . 'onMemberCycleHalf'
            ),

            // ---- Boîtier à clés ---------------------------------------------
            new AutomaticMail(
                'code-new',
                'Nouveau code du boîtier',
                self::CATEGORY_KEY_BOX,
                'Quand un membre enregistre un nouveau code pour le boîtier à clés : le mail rappelle l\'ancien et le nouveau code.',
                'Membre (auteur du code)',
                AutomaticMail::SENDER_SHIFT,
                '[ESPACE MEMBRES] Nouveau code boîtier clefs',
                'emails/code_new.html.twig',
                ['code' => 'Le nouveau code', 'codes' => 'Les codes précédents', 'changeCodeUrl' => 'Lien pour confirmer le changement', 'wiki_keys_url' => 'Lien vers la documentation du boîtier (WIKI_KEYS_URL)'],
                null,
                $listener . 'onCodeNew',
                true
            ),
            new AutomaticMail(
                'code-change-check',
                'Changement de code à confirmer',
                self::CATEGORY_KEY_BOX,
                'Le soir, par la commande planifiée app:code:verify_change, si le membre qui a créé le dernier code n\'a pas confirmé l\'avoir changé sur le boîtier.',
                'Membre (auteur du code)',
                AutomaticMail::SENDER_SHIFT,
                '[ESPACE MEMBRES] As tu réussi à changer le code du boîtier ?',
                'emails/code_need_change_confirmation.html.twig',
                ['code' => 'Le code', 'changeCodeUrl' => 'Lien pour confirmer le changement'],
                null,
                'App\Command\VerifyCodeChangeCommand::execute'
            ),

            // ---- Événements ----------------------------------------------------
            new AutomaticMail(
                'proxy-owner',
                'Procuration reçue',
                self::CATEGORY_EVENT,
                'Quand une procuration est donnée pour un événement (assemblée générale...). Répondre écrit à la personne qui donne sa procuration.',
                'Membre (reçoit la procuration)',
                AutomaticMail::SENDER_MEMBER,
                '[« titre de l\'événement »] procuration',
                'emails/proxy_owner.html.twig',
                ['proxy' => 'La procuration (et son événement)', 'ownerBeneficiary' => 'Le membre qui la reçoit', 'giverMainBeneficiary' => 'Le membre qui la donne'],
                null,
                $listener . 'onEventProxyCreated'
            ),
            new AutomaticMail(
                'proxy-giver',
                'Procuration donnée',
                self::CATEGORY_EVENT,
                'Quand une procuration est donnée pour un événement. Répondre écrit à la personne qui reçoit la procuration.',
                'Membre (donne la procuration)',
                AutomaticMail::SENDER_MEMBER,
                '[« titre de l\'événement »] ta procuration',
                'emails/proxy_giver.html.twig',
                ['proxy' => 'La procuration (et son événement)', 'ownerBeneficiary' => 'Le membre qui la reçoit', 'giverMainBeneficiary' => 'Le membre qui la donne'],
                null,
                $listener . 'onEventProxyCreated'
            ),

            // ---- Alertes pour l'équipe -----------------------------------
            new AutomaticMail(
                'shift-alerts',
                'Alerte créneaux peu remplis',
                self::CATEGORY_TEAM,
                'Par la commande planifiée app:shift:send_alerts, quand des créneaux à venir manquent de monde. Le contenu SHIFT_ALERT_EMAIL, s\'il existe, remplace le texte ci-dessous.',
                'Adresses de la commande (--emails)',
                AutomaticMail::SENDER_SHIFT,
                '[ALERTE CRENEAUX] « date »',
                'emails/shift_alerts_default.html.twig',
                ['alerts' => 'Les créneaux en manque (créneau et problème)', 'date' => 'Le jour concerné'],
                'SHIFT_ALERT_EMAIL',
                $listener . 'onShiftAlerts'
            ),
            new AutomaticMail(
                'shift-late-alerts',
                'Alerte membres en retard de créneaux',
                self::CATEGORY_TEAM,
                'Par la commande app:shift:send_late_shifters (si elle est planifiée) : liste des membres en retard de créneaux. Le contenu SHIFT_LATE_ALERT_EMAIL, s\'il existe, remplace le texte ci-dessous.',
                'Adresses de la commande (--emails)',
                AutomaticMail::SENDER_SHIFT,
                '[ALERTE RETARDS] Membres en retard de créneaux',
                'emails/shift_late_alerts_default.html.twig',
                ['membership_late_alerts' => 'Les comptes en retard (bénéficiaires et retard)'],
                'SHIFT_LATE_ALERT_EMAIL',
                'App\Command\AmbassadorShiftTimeLogCommand::sendAlertsByEmail'
            ),
        ];
    }
}
