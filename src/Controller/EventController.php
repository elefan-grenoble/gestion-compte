<?php

namespace App\Controller;

use App\Entity\Beneficiary;
use App\Entity\Event;
use App\Entity\Proxy;
use App\Event\EventProxyCreatedEvent;
use App\Form\ProxyType;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use App\Entity\EventKind;

/**
 * Event controller.
 *
 * @Route("events")
 */
class EventController extends AbstractController
{
    /**
     * Event widget display.
     *
     * @Route("/widget", name="event_widget", methods={"GET"})
     */
    public function widgetAction(Request $request)
    {
        $em = $this->getDoctrine()->getManager();

        $buckets = [];
        $eventKind = null;
        $eventDateMax = null;

        $filter_title = $request->query->has('title') ? ($request->get('title') == 1) : false;
        $filter_links = $request->query->has('links') ? ($request->get('links') == 1) : false;
        $filter_date_max = $request->query->has('date_max') ? ($request->get('date_max') ? new \DateTime($request->get('date_max')) : null) : null;
        if ($filter_date_max) {
            $eventDateMax = clone $filter_date_max;
            $eventDateMax->modify('+1 day');  // also return events happening on max date
        }
        $filter_limit = $request->query->has('limit') ? ($request->get('limit') ? $request->get('limit') : null) : null;

        $filter_event_kind_id = $request->get('event_kind_id');
        if ($filter_event_kind_id) {
            $eventKind = $em->getRepository(EventKind::class)->find($filter_event_kind_id);
        }

        $events = $em->getRepository(Event::class)->findFutureOrOngoing($eventKind, false, $eventDateMax, $filter_limit);

        return $this->render('event/_partial/widget.html.twig', [
            'events' => $events,
            'eventKind' => $eventKind,
            'title' => $filter_title,
            'links' => $filter_links,
            'maxDate' => $filter_date_max,
        ]);
    }

    /**
     * Event home.
     *
     * @Route("/", name="event_index", methods={"GET"})
     *
     * @Security("is_granted('ROLE_USER')")
     */
    public function indexAction(Request $request)
    {
        $em = $this->getDoctrine()->getManager();

        $eventsFuture = $em->getRepository(Event::class)->findFutures();
        $eventsOngoing = $em->getRepository(Event::class)->findOngoing();
        $eventsPast = $em->getRepository(Event::class)->findPast();

        return $this->render('event/index.html.twig', [
            'eventsFuture' => $eventsFuture,
            'eventsOngoing' => $eventsOngoing,
            'eventsPast' => $eventsPast,
        ]);
    }

    /**
     * Event detail.
     *
     * @Route("/{id}", name="event_detail", methods={"GET"})
     */
    public function detailAction(Request $request, Event $event)
    {
        $em = $this->getDoctrine()->getManager();

        return $this->render('event/detail.html.twig', [
            'event' => $event,
        ]);
    }

    /**
     * Proxy new.
     *
     * @Route("/{id}/proxy/give", name="event_proxy_give", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_USER')")
     */
    public function giveProxyAction(Event $event, Request $request, EventDispatcherInterface $event_dispatcher)
    {
        $em = $this->getDoctrine()->getManager();
        $current_app_user = $this->get('security.token_storage')->getToken()->getUser();
        $max_event_proxy_per_member = $this->getParameter('max_event_proxy_per_member');

        // check if member hasn't already given a proxy
        $member_given_proxy = $em->getRepository(Proxy::class)->findOneBy(['event' => $event, 'giver' => $current_app_user->getBeneficiary()->getMembership()]);
        if ($member_given_proxy) {
            $this->addFlash('error', 'Oups, tu as déjà donné une procuration');

            return $this->redirectToRoute('homepage');
        }

        // check if member hasn't already received a proxy
        $membership = $current_app_user->getBeneficiary()->getMembership();
        $beneficiaries = $membership->getBeneficiaries();
        $beneficiariesId = array_map(function (Beneficiary $beneficiary) {
            return $beneficiary->getId();
        }, $beneficiaries->toArray());
        $member_received_proxies = $em->getRepository(Proxy::class)->findBy(
            [
                'owner' => $beneficiariesId,
                'event' => $event,
            ]
        );
        if ($member_received_proxies) {
            foreach ($member_received_proxies as $rp) {
                if ($rp->getGiver()) { // someone give a proxy
                    $this->addFlash('error', 'Oups, ' . $rp->getGiver() . ' a donné une procuration à ' . $rp->getOwner() . ', il compte dessus !');

                    return $this->redirectToRoute('homepage');
                }   // no-one give a proxy, lets remove the waiting one
                $em->remove($rp);
                // $em->flush();

            }
        }

        // check if member is allowed to vote
        $registrationDuration = $this->getParameter('registration_duration');
        if ($registrationDuration) {
            $minDateOfLastRegistration = clone $event->getMaxDateOfLastRegistration();
            $minDateOfLastRegistration->modify('-' . $registrationDuration);
            $lastRegistration = $membership->getLastRegistration();
            if (!$lastRegistration || $lastRegistration->getDate() < $minDateOfLastRegistration) {
                $this->addFlash('error', 'Oups, seuls les membres qui ont adhéré ou ré-adhéré après le '
                    . $minDateOfLastRegistration->format('d M Y')
                    . ' peuvent voter à cet événement. Pense à mettre à jour ton adhésion pour participer !');

                return $this->redirectToRoute('homepage');
            }
        }
        if (!$membership->hasValidRegistrationBefore($event->getMaxDateOfLastRegistration())) {
            $this->addFlash('error', 'Oups, seuls les membres qui ont adhéré ou ré-adhéré avant le '
                . $event->getMaxDateOfLastRegistration()->format('d M Y')
                . ' peuvent voter à cet événement. Pense à mettre à jour ton adhésion pour participer !');

            return $this->redirectToRoute('homepage');
        }

        // check if event is past
        if ($event->getIsPast()) {
            $this->addFlash('error', 'Événement passé');

            return $this->redirectToRoute('homepage');
        }

        // default proxy form
        $form = $this->createFormBuilder()
            ->setAction($this->generateUrl('event_proxy_give', ['id' => $event->getId()]))
            ->setMethod('POST')
            ->getForm()
        ;
        $form->handleRequest($request);

        // anonymousProxy ?
        if ($form->isSubmitted() && $form->isValid()) {
            $proxy = $em->getRepository(Proxy::class)->findOneBy(['event' => $event, 'giver' => null]);
            if (!$proxy) {
                $proxy = new Proxy();
                $proxy->setEvent($event);
            }

            $proxy->setGiver($current_app_user->getBeneficiary()->getMembership());
            $em->persist($proxy);
            $em->flush();
            $this->addFlash('success', 'Procuration acceptée !');

            if ($proxy->getGiver() && $proxy->getOwner()) {
                $event_dispatcher->dispatch(new EventProxyCreatedEvent($proxy), EventProxyCreatedEvent::NAME);
            }

            return $this->redirectToRoute('homepage');
        }

        // proxy with a given beneficiary
        if ($request->get('beneficiary') > 0) {
            $em = $this->getDoctrine()->getManager();
            $beneficiary = $em->getRepository(Beneficiary::class)->find($request->get('beneficiary'));
            if ($beneficiary) {
                // check if member hasn't already given a proxy
                $member_giver_proxies = $em->getRepository(Proxy::class)->findBy(
                    ['giver' => $beneficiary->getMembership(), 'event' => $event]
                );
                if (count($member_giver_proxies) > 0) {
                    $this->addFlash('error', $beneficiary->getPublicDisplayNameWithMemberNumber() . ' a déjà donné sa procuration');

                    return $this->redirectToRoute('homepage');
                }

                // check if member doesn't already have maximum number of procuration(s)
                $beneficiaries_ids = [];
                foreach ($beneficiary->getMembership()->getBeneficiaries() as $b) {
                    $beneficiaries_ids[] = $b;
                }
                $member_owner_proxies = $em->getRepository(Proxy::class)->findBy(
                    ['owner' => $beneficiaries_ids, 'event' => $event]
                );
                if (count($member_owner_proxies) >= $max_event_proxy_per_member) {
                    $this->addFlash('error', $beneficiary->getPublicDisplayNameWithMemberNumber() . ' accepte déjà de prendre le nombre maximal de procurations (' . $max_event_proxy_per_member . ')');

                    return $this->redirectToRoute('homepage');
                }

                // create proxy
                $proxy = new Proxy();
                $proxy->setEvent($event);
                $proxy->setOwner($beneficiary);
                $proxy->setGiver($current_app_user->getBeneficiary()->getMembership());

                $confirm_form = $this->createForm(ProxyType::class, $proxy);
                $confirm_form->handleRequest($request);

                if ($confirm_form->isSubmitted() && $confirm_form->isValid()) {
                    $em = $this->getDoctrine()->getManager();
                    $em->persist($proxy);
                    $em->flush();
                    $this->addFlash('success', 'Procuration donnée à ' . $proxy->getOwner()->getMembership()->getMemberNumberWithBeneficiaryListString() . ' !');

                    if ($proxy->getGiver() && $proxy->getOwner()) {
                        $event_dispatcher->dispatch(new EventProxyCreatedEvent($proxy), EventProxyCreatedEvent::NAME);
                    }

                    return $this->redirectToRoute('homepage');
                }

                return $this->render('default/event/proxy/give.html.twig', [
                    'event' => $event,
                    'form' => $form->createView(),
                    'confirm_form' => $confirm_form->createView(),
                ]);

            }

            return $this->redirectToRoute('homepage');

        }

        // search beneficiary whom to give proxy
        $search_form = $this->createFormBuilder()
            ->setAction($this->generateUrl('event_proxy_find_beneficiary', ['id' => $event->getId()]))
            ->add('firstname', TextType::class, ['label' => 'le prénom'])
            ->setMethod('POST')
            ->getForm()
        ;

        return $this->render('default/event/proxy/give.html.twig', [
            'event' => $event,
            'form' => $form->createView(),
            'search_form' => $search_form->createView(),
        ]);
    }

    /**
     * Generate a page for a beneficiary to choose a proxy able to vote for an event.
     * Automatically remove:
     * - the withdrawn members
     * - the members without any registration before the date limit of the event
     * - and if a registration_duration is defined, the members with an expired registration.
     *
     * Goes with the Twig template views/beneficiary/find_member_number.html.twig
     *
     * @Route("/{id}/proxy/find_beneficiary", name="event_proxy_find_beneficiary", methods={"POST"})
     *
     * @Security("is_granted('ROLE_USER')")
     */
    public function findBeneficiaryAction(Event $event, Request $request)
    {
        $em = $this->getDoctrine()->getManager();
        $current_app_user = $this->get('security.token_storage')->getToken()->getUser();

        $membership = $current_app_user->getBeneficiary()->getMembership();

        $registrationDuration = $this->getParameter('registration_duration');

        $search_form = $this->createFormBuilder()
            ->setAction($this->generateUrl('event_proxy_find_beneficiary', ['id' => $event->getId()]))
            ->add('firstname', TextType::class, ['label' => 'le prénom'])
            ->setMethod('POST')
            ->getForm()
        ;

        $search_form->handleRequest($request);
        if ($search_form->isSubmitted() && $search_form->isValid()) {
            $firstname = $search_form->get('firstname')->getData();
            $qb = $em->createQueryBuilder();
            $beneficiaries_request = $qb->select('b')->from('App\Entity\Beneficiary', 'b')
                ->join('b.user', 'u')
                ->join('b.membership', 'm')
                ->leftJoin('m.registrations', 'r')
                ->where($qb->expr()->like('b.firstname', $qb->expr()->literal('%' . $firstname . '%')))
                ->andWhere('m.withdrawn != 1 or m.withdrawn is NULL')
                ->andWhere('m != :current_member')
                ->setParameter('current_member', $membership)
                ->andWhere('r.date < :max_last_registration')
                ->setParameter('max_last_registration', $event->getMaxDateOfLastRegistration())
            ;

            if ($registrationDuration) {
                $minLastRegistration = clone $event->getMaxDateOfLastRegistration();
                $minLastRegistration->modify('-' . $registrationDuration);

                $beneficiaries_request = $beneficiaries_request
                    ->andWhere('r.date >= :min_last_registration')
                    ->setParameter('min_last_registration', $minLastRegistration)
                ;
            }

            $beneficiaries = $beneficiaries_request
                ->orderBy('m.member_number', 'ASC')
                ->getQuery()
                ->getResult()
            ;

            // In hours, possibly with a fraction. Left empty in the .env, it counts as 0.
            $min_time_count = (float) $this->getParameter('time_after_which_members_are_late_with_shifts');

            $filtered_beneficiaries = array_filter(
                $beneficiaries,
                function ($b) use ($min_time_count) {
                    return $b->getMembership()->getShiftTimeCount() > $min_time_count * 60;
                }
            );

            if (count($filtered_beneficiaries) != count($beneficiaries)) {
                $this->addFlash('notice', 'Certains bénéficiaires ne sont pas présents dans '
                    . "cette liste, car leur compte est en dessous de la limite d'heure de retard.");
            }

            return $this->render('beneficiary/find_member_number.html.twig', [
                'form' => null,
                'beneficiaries' => $filtered_beneficiaries,
                'return_path' => 'event_proxy_give',
                'routeParam' => 'beneficiary',
                'params' => ['id' => $event->getId()],
            ]);
        }

        $this->addFlash('error', "oups, quelque chose s'est mal passé");

        return $this->redirectToRoute('event_proxy_give', ['id' => $event->getId()]);
    }

    /**
     * Proxy remove.
     *
     * @Route("/{id}/proxy/{proxy}/remove", name="event_proxy_lite_delete", methods={"GET"})
     *
     * @Security("is_granted('ROLE_USER')")
     */
    public function deleteProxyLiteAction(Event $event, Proxy $proxy, Request $request)
    {
        $em = $this->getDoctrine()->getManager();
        $current_app_user = $this->get('security.token_storage')->getToken()->getUser();

        if (($proxy->getEvent() === $event) && $proxy->getOwner() && ($proxy->getOwner()->getUser() == $current_app_user)) {
            $em->remove($proxy);
            $em->flush();

            $this->addFlash('success', 'Ok, bien reçu');
        }

        return $this->redirectToRoute('homepage');
    }

    /**
     * Proxy take.
     *
     * @Route("/{id}/proxy/take", name="event_proxy_take", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_USER')")
     */
    public function acceptProxyAction(Event $event, Request $request, EventDispatcherInterface $event_dispatcher)
    {
        $em = $this->getDoctrine()->getManager();
        $current_app_user = $this->get('security.token_storage')->getToken()->getUser();

        // check if member hasn't already given a proxy
        $myproxy = $em->getRepository(Proxy::class)->findOneBy(
            ['event' => $event, 'giver' => $current_app_user->getBeneficiary()->getMembership()]
        );
        if ($myproxy) {
            $this->addFlash('error', 'Oups, tu as déjà donné une procuration');

            return $this->redirectToRoute('homepage');
        }

        // check if member is allowed to vote
        $registrationDuration = $this->getParameter('registration_duration');
        if ($registrationDuration) {
            $minDateOfLastRegistration = clone $event->getMaxDateOfLastRegistration();
            $minDateOfLastRegistration->modify('-' . $registrationDuration);
            $lastRegistration = $current_app_user->getBeneficiary()->getMembership()->getLastRegistration();
            if (!$lastRegistration || $lastRegistration->getDate() < $minDateOfLastRegistration) {
                $this->addFlash('error', 'Oups, seuls les membres qui ont adhéré ou ré-adhéré après le '
                    . $minDateOfLastRegistration->format('d M Y')
                    . ' peuvent voter à cet événement. Pense à mettre à jour ton adhésion pour participer !');

                return $this->redirectToRoute('homepage');
            }
        }
        if (!$current_app_user->getBeneficiary()->getMembership()->hasValidRegistrationBefore($event->getMaxDateOfLastRegistration())) {
            $this->addFlash('error', 'Oups, seuls les membres qui ont adhéré ou ré-adhéré avant le '
                . $event->getMaxDateOfLastRegistration()->format('d M Y')
                . ' peuvent voter à cet événement. Pense à mettre à jour ton adhésion pour participer !');

            return $this->redirectToRoute('homepage');
        }

        $proxy = $em->getRepository(Proxy::class)->findOneBy(['event' => $event, 'owner' => null]);
        if (!$proxy) {
            $proxy = new Proxy();
            $proxy->setEvent($event);
        }
        $form = $this->createForm(ProxyType::class, $proxy);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // check if member doesn't already have the maximum nomber of proxies (%max_event_proxy_per_member%)
            $max_event_proxy_per_member = $this->getParameter('max_event_proxy_per_member');
            $myproxy = $em->getRepository(Proxy::class)->findBy(['event' => $event, 'owner' => $form->getData()->getOwner()]);
            if (count($myproxy) >= $max_event_proxy_per_member) {
                $this->addFlash('error', $form->getData()->getOwner()->getFirstname() . ' accepte déjà ' . $max_event_proxy_per_member . ' procuration.');

                return $this->redirectToRoute('event_proxy_take', ['id' => $event->getId()]);
            }

            // save proxy
            $em->persist($proxy);
            $em->flush();
            $this->addFlash('success', 'Procuration acceptée !');

            if ($proxy->getGiver() && $proxy->getOwner()) {
                $event_dispatcher->dispatch(new EventProxyCreatedEvent($proxy), EventProxyCreatedEvent::NAME);
            }

            return $this->redirectToRoute('homepage');
        }

        return $this->render('default/event/proxy/take.html.twig', [
            'event' => $event,
            'form' => $form->createView(),
        ]);
    }
}
