<?php

namespace App\Controller;

use App\Entity\Membership;
use App\Providers\Helloasso\HelloassoClient;
use App\Providers\Helloasso\HelloassoNotificationRequest;
use App\Providers\Helloasso\HelloassoPaymentHandler;
use App\Service\MembershipService;
use App\Service\ShiftService;
use App\Twig\EditableText;
use App\Twig\EditableTextException;
use App\Twig\Extension\AppExtension;
use Psr\Http\Client\ClientExceptionInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use App\Entity\DynamicContent;
use App\Entity\Event;
use App\Entity\Shift;
use App\Entity\SocialNetwork;
use Symfony\Component\HttpFoundation\RedirectResponse;

class DefaultController extends AbstractController
{
    /**
     * Re-registration message when the dynamic content REREGISTRATION_MESSAGE is missing or invalid.
     */
    private const REREGISTRATION_MESSAGE_DEFAULT = "Ton adhésion expire dans {{ remainingDays }} jours.\n\n"
        . 'Tu peux ré-adhérer en ligne par carte bancaire ou bien au bureau des membres par chèque, espèce ou {{ local_currency_name }}.';

    /**
     * @Route("/", name="homepage")
     */
    public function indexAction(Request $request, MembershipService $membership_service, ShiftService $shift_service, EditableText $editableText)
    {
        $first = null;
        $reregistrationMessage = '';
        $em = $this->getDoctrine()->getManager();
        $securityContext = $this->container->get('security.authorization_checker');

        if ($securityContext->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            $current_app_user = $this->get('security.token_storage')->getToken()->getUser();

            if ($current_app_user->getBeneficiary() != null) { // member only

                /** @var Membership $membership */
                $membership = $current_app_user->getBeneficiary()->getMembership();

                if ($membership->getWithdrawn()) {
                    $this->container->get('security.token_storage')->setToken(null);
                    $this->container->get('session')->invalidate();
                    $this->addFlash('error', 'Compte fermé !');

                    return $this->redirectToRoute('homepage');
                }

                $cycle_end = $membership_service->getEndOfCycle($membership);
                $dayAfterEndOfCycle = clone $cycle_end;
                $dayAfterEndOfCycle->modify('+1 day');
                $profileUrlHtml = '<a style="text-decoration:underline;color:white;" href="' . $this->get('router')->generate('fos_user_profile_show') . '"><i class="material-icons tiny">settings</i> ton profil</a>.';
                if ($membership->getFrozenChange() && !$membership->getFrozen()) {
                    $now = new \DateTime('now');
                    $this->addFlash(
                        'warning',
                        'Comme demandé, ton compte sera gelé dans '
                        . date_diff($now, $cycle_end)->format('%a jours')
                        . ', le <strong>' . $this->container->get('twig')->getExtension(AppExtension::class)->date_fr_long($dayAfterEndOfCycle) . '</strong>.'
                        . '<br />Pour annuler, visite ' . $profileUrlHtml
                    );
                }
                if ($membership->getFrozenChange() && $membership->getFrozen()) {
                    $now = new \DateTime('now');
                    $this->addFlash(
                        'notice',
                        'Comme demandé, ton compte sera dégelé dans '
                        . date_diff($now, $cycle_end)->format('%a jours')
                        . ', le <strong>' . $this->container->get('twig')->getExtension(AppExtension::class)->date_fr_long($dayAfterEndOfCycle) . '</strong>.'
                        . '<br />Pour annuler, visite ' . $profileUrlHtml
                    );
                }

                if ($membership_service->canRegister($membership)) {
                    if ($membership->getRegistrations()->count() <= 0) {
                        $this->addFlash('warning', 'Pour poursuivre entre ton adhésion en ligne !');
                    } else {
                        $remainder = $membership_service->getRemainder($membership);
                        $remainingDays = intval($remainder->format('%R%a'));
                        if ($remainingDays < 0) {
                            $this->addFlash('error', 'Oups, ton adhésion a expiré il y a ' . $remainder->format('%a jours') . '... n\'oublie pas de ré-adhérer !');
                        } else {
                            $reregistrationMessage = $this->reregistrationMessage($editableText, $remainingDays, $membership_service->getExpire($membership));
                        }
                    }
                } elseif ($membership->getRegistrations()->count() <= 0) {
                    $this->addFlash('error', 'Aucune adhésion enregistrée !');
                }
            }
        } else {
            $from = new \DateTime('today');
            $to = new \DateTime();
            $to->modify('+7 days');
            $shifts = $em->getRepository(Shift::class)->findFrom($from, $to);
            $bucketsByDay = $shift_service->generateShiftBucketsByDayAndJob($shifts);

            return $this->render('default/index_anon.html.twig', [
                'bucketsByDay' => $bucketsByDay,
                'hours' => $this->getHours(),
            ]);
        }

        $eventsFutureOrOngoing = $em->getRepository(Event::class)->findFutureOrOngoing();
        $eventsFutureOrOngoingDisplayedHome = $em->getRepository(Event::class)->findFutureOrOngoing(null, true);
        $dynamicContentTop = $em->getRepository(DynamicContent::class)->findOneByCode('HOME_TOP')->getContent();
        $dynamicContentBottom = $em->getRepository(DynamicContent::class)->findOneByCode('HOME_BOTTOM')->getContent();

        return $this->render('default/index.html.twig', [
            'eventsFutureOrOngoing' => $eventsFutureOrOngoing,
            'eventsFutureOrOngoingDisplayedHome' => $eventsFutureOrOngoingDisplayedHome,
            'dynamicContentTop' => $dynamicContentTop,
            'dynamicContentBottom' => $dynamicContentBottom,
            'reregistrationMessage' => $reregistrationMessage,
        ]);
    }

    /**
     * The dynamic content REREGISTRATION_MESSAGE with its Twig variables replaced.
     */
    private function reregistrationMessage(EditableText $editableText, int $remainingDays, ?\DateTime $expirationDate): string
    {
        $dynamicContent = $this->getDoctrine()->getRepository(DynamicContent::class)->findOneBy(['code' => 'REREGISTRATION_MESSAGE']);
        $content = $dynamicContent ? $dynamicContent->getContent() : self::REREGISTRATION_MESSAGE_DEFAULT;
        $variables = ['remainingDays' => $remainingDays, 'expirationDate' => $expirationDate];

        try {
            return $editableText->render((string) $content, $variables);
        } catch (EditableTextException $e) {
            // an invalid content must not break the home page
            return $editableText->render(self::REREGISTRATION_MESSAGE_DEFAULT, $variables);
        }
    }

    public function footerAction()
    {
        $em = $this->getDoctrine()->getManager();

        $socialNetworks = $em->getRepository(SocialNetwork::class)->findAllDisplayedFooter();

        return $this->render('_partial/footer.html.twig', [
            'socialNetworks' => $socialNetworks,
        ]);
    }

    /**
     * @Route("/about", name="about")
     */
    public function aboutAction()
    {
        return $this->render('default/about.html.twig', []);
    }

    /**
     * @Route("/schedule", name="schedule", methods={"GET","POST"})
     *
     * @Security("is_granted('IS_AUTHENTICATED_REMEMBERED', user)")
     *
     * @return RedirectResponse|Response
     */
    public function scheduleAction(ShiftService $shift_service)
    {
        $em = $this->getDoctrine()->getManager();

        $from = new \DateTime('today');
        $to = new \DateTime();
        $to->modify('+7 days');
        $shifts = $em->getRepository(Shift::class)->findFrom($from, $to);
        $bucketsByDay = $shift_service->generateShiftBucketsByDayAndJob($shifts);

        return $this->render('booking/schedule.html.twig', [
            'bucketsByDay' => $bucketsByDay,
            'hours' => $this->getHours(),
        ]);
    }

    private function getHours()
    {
        $hours = [];
        for ($i = 6; $i < 22; ++$i) { // todo put this in conf
            $hours[] = $i;
        }

        return $hours;
    }

    /**
     * @Route("/helloassoNotify", name="helloasso_notify", methods={"POST"})
     */
    public function helloassoNotify(Request $request, HelloassoClient $helloassoClient, HelloassoPaymentHandler $handler): Response
    {
        try {
            $notification = HelloassoNotificationRequest::createFromRequest($request);
        } catch (\InvalidArgumentException $e) {
            return new Response($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (!$notification->isPaymentValidated()) {
            return new Response('Successfully handled, but not validated payment.', Response::HTTP_OK);
        }

        // le webhook reçoit les paiements de tous les formulaires de l'organisation (précommandes, dons...),
        // seuls ceux du formulaire d'adhésion doivent être traités comme des adhésions
        $membershipFormSlug = $this->getParameter('helloasso_campaign_slug');

        // pré-filtre : évite l'appel à l'api helloasso quand la notification indique déjà un autre formulaire
        // (la notification n'est pas authentifiée : ce n'est qu'un raccourci, la vérification fait foi plus bas)
        $notificationFormSlug = $notification->data['order']['formSlug'] ?? null;
        if ($membershipFormSlug && $notificationFormSlug && $notificationFormSlug !== $membershipFormSlug) {
            return new Response('Successfully handled, but not a membership payment.', Response::HTTP_OK);
        }

        // la notification devrait pouvoir être traitée directement, mais la signature permettant d'authentifier
        // les notifications ne sont disponibles que pour les partenaires pour le moment
        // https://dev.helloasso.com/docs/secure-webhook#signature-de-notification
        // On va donc chercher les données depuis l'api helloasso pour s'assurer que les données sont correctes
        if (!$helloassoClient->isConfigured()) {
            return new Response('HelloAsso is not configured on this instance.', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        // the id is pasted into the API path: only a payment number may reach it
        $paymentId = $notification->data['id'] ?? null;
        if (!is_int($paymentId) && !(is_string($paymentId) && ctype_digit($paymentId))) {
            return new Response('invalid payment id in helloasso notification', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $payment = $helloassoClient->getPayment((string) $paymentId);
        } catch (ClientExceptionInterface $e) {
            return new Response($e->getMessage(), Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        // vérification sur les données de l'api, seules fiables
        if ($membershipFormSlug && ($payment->order->formSlug ?? null) !== $membershipFormSlug) {
            return new Response('Successfully handled, but not a membership payment.', Response::HTTP_OK);
        }

        $handler->savePayments([$payment]);

        return new Response('Successfully handled.', Response::HTTP_CREATED);
    }
}
