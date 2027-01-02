<?php

namespace App\Controller;

use DateTime;
use App\Entity\Beneficiary;
use App\Entity\Job;
use App\Entity\Shift;
use App\Event\ShiftDeletedEvent;
use App\Form\AutocompleteBeneficiaryType;
use App\Form\RadioChoiceType;
use App\Form\ShiftType;
use App\Repository\JobRepository;
use App\Security\ShiftVoter;
use App\Service\MembershipService;
use App\Service\ShiftService;
use App\Service\TimeLogService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Security as SecurityUser;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Component\Form\Form;

/**
 * Booking controller.
 *
 * @Route("booking")
 */
class BookingController extends AbstractController
{
    /**
     * @var bool
     */
    private $use_fly_and_fixed;
    private $display_name_shifters;

    /**
     * @var SecurityUser
     */
    private $security;

    public function __construct(bool $use_fly_and_fixed, bool $display_name_shifters, SecurityUser $security)
    {
        $this->use_fly_and_fixed = $use_fly_and_fixed;
        $this->display_name_shifters = $display_name_shifters;
        $this->security = $security;
    }

    public function homepageDashboardAction(): Response
    {
        return $this->render('booking/home_dashboard.html.twig');
    }

    public function homepageShiftsAction(MembershipService $membership_service): Response
    {
        $em = $this->getDoctrine()->getManager();

        $member = $this->getUser()->getBeneficiary()->getMembership();

        $period_positions = $membership_service->getPeriodPositions($member);
        $preceding_previous_cycle_start = $membership_service->getStartOfCycle($member, -1 * $this->getParameter('max_nb_of_past_cycles_to_display'));
        $next_cycle_end = $membership_service->getEndOfCycle($member, 1);
        $shifts_by_cycle = $em->getRepository(Shift::class)->findShiftsByCycles($member, $preceding_previous_cycle_start, $next_cycle_end);

        $shiftFreeForms = [];
        foreach ($shifts_by_cycle as $key => $shifts) {
            foreach ($shifts as $shift) {
                $shiftFreeForms[$shift->getId()] = $this->createShiftFreeForm($shift)->createView();
            }
        }

        return $this->render('booking/home_booked_shifts.html.twig', [
            'period_positions' => $period_positions,
            'shifts_by_cycle' => $shifts_by_cycle,
            'shift_free_forms' => $shiftFreeForms,
        ]);
    }

    /**
     * @Route("/", name="booking", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_USER')")
     */
    public function indexAction(Request $request, MembershipService $membership_service, ShiftService $shift_service)
    {
        $em = $this->getDoctrine()->getManager();

        $mode = null;
        if ($this->getUser()->getBeneficiary() == null) {
            $this->addFlash('error', 'Oups, tu n\'as pas de bénéficiaire enregistré ! MODE ADMIN');

            return $this->redirectToRoute('booking_admin');
        }
        if (!$membership_service->isUptodate($this->getUser()->getBeneficiary()->getMembership())) {
            $remainder = $membership_service->getRemainder($this->getUser()->getBeneficiary()->getMembership());
            $this->addFlash('warning', 'Oups, ton adhésion a expiré il y a ' . $remainder->format('%a jours') . '... n\'oublie pas de ré-adhérer pour effectuer ton bénévolat !');

            return $this->redirectToRoute('homepage');
        }
        if ($this->getUser()->getBeneficiary()->getMembership()->getFrozen()) {
            $this->addFlash('warning', 'Oups, ton compte est gelé ❄️ !<br />Dégel pour réserver 😉');

            return $this->redirectToRoute('homepage');
        }


        $beneficiaries = $this->getUser()->getBeneficiary()->getMembership()->getBeneficiaries();

        $beneficiaryForm = $this->createFormBuilder()
            ->setAction($this->generateUrl('booking'))
            ->setMethod('POST')
            ->add('beneficiary', EntityType::class, [
                'label' => 'Réserver un créneau pour',
                'required' => true,
                'class' => 'App:Beneficiary',
                'choices' => $beneficiaries,
                'choice_label' => 'firstname',
                'multiple' => false,
            ])
            ->getForm()
        ;

        $beneficiaryForm->handleRequest($request);

        // beneficiary selected, or only one beneficiary
        if ($beneficiaryForm->isSubmitted() || $beneficiaries->count() == 1) {
            if ($beneficiaries->count() > 1) {
                $beneficiary = $beneficiaryForm->get('beneficiary')->getData();
            } else {
                $beneficiary = $beneficiaries->first();
            }

            $shifts = $em->getRepository(Shift::class)->findFutures(null, null, $this->display_name_shifters);
            $bucketsByDay = $shift_service->generateShiftBucketsByDayAndJob($shifts);

            $hours = [];
            for ($i = 6; $i < 22; ++$i) { // todo put this in conf
                $hours[] = $i;
            }

            return $this->render('booking/index.html.twig', [
                'bucketsByDay' => $bucketsByDay,
                'hours' => $hours,
                'beneficiary' => $beneficiary,
                'jobs' => $em->getRepository(Job::class)->findByEnabled(true),
            ]);

        }   // no beneficiary selected

        return $this->render('booking/index.html.twig', [
            'beneficiary_form' => $beneficiaryForm->createView(),
        ]);

    }

    /**
     * @Route("/bucket/{id}/show/for/{beneficiary}/cycle/{cycle}", name="bucket_show_for_beneficiary", methods={"GET"})
     *
     * @Security("is_granted('ROLE_USER')")
     */
    public function showBucketForBeneficiaryAction(Shift $shift, Beneficiary $beneficiary, int $cycle, ShiftService $shift_service): Response
    {
        $bucket = $shift_service->getShiftBucketFromShift($shift);

        return $this->render('booking/_partial/bucket.html.twig', [
            'bucket' => $bucket,
            'beneficiary' => $beneficiary,
            'cycle' => $cycle,
        ]);
    }

    /**
     * @Route("/bucket/{id}/show", name="bucket_show", methods={"GET"})
     */
    public function showBucketAction(Shift $shift, ShiftService $shift_service): Response
    {
        $bucket = $shift_service->getShiftBucketFromShift($shift);

        return $this->render('booking/_partial/bucket.html.twig', [
            'bucket' => $bucket,
            'beneficiary' => null,
            'display_names' => !is_null($this->security->getUser()),
        ]);
    }

    /**
     * @Route("/day/{day}/{beneficiary}/{cycle}", name="booking_by_day", methods={"GET","POST"})
     */
    public function indexByDayAction(Request $request, string $day, ?Beneficiary $beneficiary = null, int $cycle = 0, ShiftService $shift_service): Response
    {
        // L'utilisateur⋅ice doit être connecté⋅e pour accéder aux données d'un bénéficiaire
        if (!is_null($beneficiary)) {
            $this->denyAccessUnlessGranted('ROLE_USER');
        }

        $day = new \DateTime($day);
        $em = $this->getDoctrine()->getManager();

        $max = clone $day;
        $max->modify('+ 1 day');

        $shifts = $em->getRepository(Shift::class)->findFrom($day, $max, null, $this->display_name_shifters);
        $bucketsByDay = $shift_service->generateShiftBucketsByDayAndJob($shifts);

        $bucketsByJob = $bucketsByDay[$day->format('d m Y')];

        $hours = [];
        for ($i = 6; $i < 22; ++$i) { // todo put this in conf
            $hours[] = $i;
        }

        return $this->render('booking/_partial/day.html.twig', [
            'bucketsByJob' => $bucketsByJob,
            'hours' => $hours,
            'beneficiary' => $beneficiary,
            'jobs' => $em->getRepository(Job::class)->findByEnabled(true),
            'current_cycle' => $cycle,
            'display_names' => !is_null($this->security->getUser()),
        ]);
    }

    /**
     * Build the filter form for the admin main page (route /booking/admin)
     * and rerun an array with the form object and the date range and the action.
     *
     * the return object :
     * array(
     *      "form":FormBuilderInterface
     *      "from" => DateTime,
     *      "to" => DateTime,
     *      "job" => Job|null,
     *      "filling" => str|null,
     *      )
     *
     * @param mixed $em
     */
    private function adminFilterFormFactory($em, Request $request): array
    {
        // default values
        $defaultFrom = new \DateTime();
        $defaultFrom->setTimestamp(strtotime('last monday', strtotime('tomorrow')));
        $defaultTo = null;
        $defaultWeek = (new \DateTime())->format('W');
        // The year this week belongs to: on January 1st, 2027, week 53 is the one of 2026.
        $defaultYear = (new \DateTime())->format('o');
        $years = $em->getRepository(Shift::class)->getYears();

        $filterForm = $this->createFormBuilder()
            ->setAction($this->generateUrl('booking_admin'))
            ->add('type', ChoiceType::class, [
                'label' => 'Type de filtre',
                'required' => true,
                'data' => 'Date',
                'choices' => [
                    'Date' => 'date',
                    'Semaine' => 'week',
                ],
            ])
            ->add('from', TextType::class, [
                'label' => 'A partir de',
                'required' => true,
                'data' => $defaultFrom->format('Y-m-d'),
                'attr' => ['class' => 'datepicker'],
            ])
            ->add('to', TextType::class, [
                'label' => 'Jusqu\'à',
                'required' => false,
                'attr' => ['class' => 'datepicker'],
            ])
            ->add('year', ChoiceType::class, [
                'required' => false,
                'choices' => array_combine($years, $years),
                'label' => 'Année',
                'data' => $defaultYear,
                'placeholder' => false,
            ])
            ->add('week', IntegerType::class, [
                'required' => false,
                'label' => 'Numéro de semaine',
                'scale' => 0,
                'data' => $defaultWeek,
                'attr' => [
                    'min' => 1,
                    // Some years have 53 weeks (2026, 2032...). Over the maximum, the
                    // browser sends nothing, even when the filter by date hides this field.
                    'max' => 53,
                ],
            ])
            ->add('job', EntityType::class, [
                'label' => 'Type de créneau',
                'class' => 'App:Job',
                'choice_label' => 'name',
                'multiple' => false,
                'required' => false,
                'query_builder' => function (JobRepository $repository) {
                    $qb = $repository->createQueryBuilder('j');

                    return $qb
                        ->where($qb->expr()->eq('j.enabled', '?1'))
                        ->setParameter('1', '1')
                        ->orderBy('j.name', 'ASC')
                    ;
                },
            ])
            ->add('filling', ChoiceType::class, [
                'label' => 'Remplissage',
                'required' => false,
                'choices' => [
                    'Complet' => 'full',
                    'Partiel' => 'partial',
                    'Vide' => 'empty',
                ],
            ])
            ->add('filter', SubmitType::class, [
                'label' => 'Filtrer',
                'attr' => ['class' => 'btn', 'value' => 'filtrer'],
            ])
            ->getForm()
        ;

        $filterForm->handleRequest($request);
        $from = $defaultFrom;
        $to = $defaultTo;
        $job = null;
        $filling = null;

        try {
            if ($filterForm->isSubmitted() && $filterForm->isValid()) {
                $job = $filterForm->get('job')->getData();
                $filling = $filterForm->get('filling')->getData();

                // selection mode based on dates
                if ($filterForm->get('type')->getData() == 'date') {
                    $from = new \DateTime($filterForm->get('from')->getData());
                    $to = $filterForm->get('to')->getData();
                    if ($to) {
                        $to = new \DateTime($to);
                    }
                    // selection mode based on week number
                } else {
                    $week = $filterForm->get('week')->getData();
                    $year = $filterForm->get('year')->getData();
                    $from = new \DateTime();
                    $from->setISODate($year, $week, 1);
                    $from->setTime(0, 0);
                    $to = clone $from;
                    $to->modify('+6 days');
                }
            }
        } catch (\Exception $ex) {
            $from = $defaultFrom;
            $to = $defaultTo;
            $job = null;
        }

        return [
            'form' => $filterForm,
            'from' => $from,
            'to' => $to,
            'job' => $job,
            'filling' => $filling,
        ];
    }

    /**
     * main administration page for booking shift.
     *
     * @Route("/admin", name="booking_admin", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_SHIFT_MANAGER')")
     */
    public function adminAction(Request $request, ShiftService $shift_service): Response
    {
        $em = $this->getDoctrine()->getManager();
        $filter = $this->adminFilterFormFactory($em, $request);

        $shifts = $em->getRepository(Shift::class)->findFrom($filter['from'], $filter['to'], $filter['job'], true);
        $bucketsByDay = $shift_service->generateShiftBucketsByDayAndJob($shifts);
        $bucketsByDay = $shift_service->filterBucketsByDayAndJobByFilling($bucketsByDay, $filter['filling']);

        return $this->render('admin/booking/index.html.twig', [
            'filterForm' => $filter['form']->createView(),
            'bucketsByDay' => $bucketsByDay,
            // a pause only means "shop closed" when no filter hides some of the shifts
            'show_pauses' => null === $filter['job'] && !$filter['filling'],
        ]);
    }

    /**
     * @Route("/admin/bucket/{id}/show", name="admin_bucket_show", methods={"GET"})
     *
     * @Security("is_granted('ROLE_SHIFT_MANAGER')")
     */
    public function showBucketForAdminAction(Request $request, Shift $bucket): Response
    {
        $em = $this->getDoctrine()->getManager();
        $shifts = $em->getRepository(Shift::class)->findBucket($bucket);

        $shiftBookForms = [];
        $shiftDeleteForms = [];
        $shiftFreeForms = [];
        $shiftValidateInvalidateForms = [];
        foreach ($shifts as $shift) {
            $shiftBookForms[$shift->getId()] = $this->createShiftBookAdminForm($shift)->createView();
            $shiftDeleteForms[$shift->getId()] = $this->createShiftDeleteForm($shift)->createView();
            $shiftFreeForms[$shift->getId()] = $this->createShiftFreeAdminForm($shift)->createView();
            $shiftValidateInvalidateForms[$shift->getId()] = $this->createShiftValidateInvalidateAdminForm($shift)->createView();
        }
        $bucketShiftAddForm = $this->createBucketShiftAddForm($bucket);
        $bucketDeleteform = $this->createBucketDeleteForm($bucket);
        $bucketLockUnlockForm = $this->createBucketLockUnlockForm($bucket);

        return $this->render('admin/booking/_partial/bucket_modal.html.twig', [
            'shifts' => $shifts,
            'bucket_shift_add_form' => $bucketShiftAddForm->createView(),
            'shift_book_forms' => $shiftBookForms,
            'shift_delete_forms' => $shiftDeleteForms,
            'shift_free_forms' => $shiftFreeForms,
            'shift_validate_invalidate_forms' => $shiftValidateInvalidateForms,
            'bucket_delete_form' => $bucketDeleteform->createView(),
            'bucket_lock_unlock_form' => $bucketLockUnlockForm->createView(),
        ]);
    }

    /**
     * When the user click on the 'edit' button on the bucket popup.
     *
     * @Route("/bucket/{id}/edit", name="bucket_edit", methods={"GET", "POST"})
     *
     * @Security("is_granted('ROLE_SHIFT_MANAGER')")
     */
    public function editBucketAction(Request $request, Shift $shift, TimeLogService $time_log_service)
    {
        $em = $this->getDoctrine()->getManager();

        $form = $this->createForm(ShiftType::class, $shift);
        // Keep a record of the shift before update
        $bucket = clone $shift;
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $shifts = $em->getRepository(Shift::class)->findBy([
                'job' => $bucket->getJob(),
                'start' => $bucket->getStart(),
                'end' => $bucket->getEnd(),
            ]);
            foreach ($shifts as $s) {
                $s->setStart($form->get('start')->getData());
                $s->setEnd($form->get('end')->getData());
                $s->setJob($form->get('job')->getData());
                if (!$this->getParameter('use_card_reader_to_validate_shifts')) {
                    // the shift was credited when it was booked: its time log follows its new hours
                    $time_log_service->syncShiftBookingTimeLog($s, $bucket->getStart());
                }
                $em->persist($s);
            }
            $em->flush();

            $this->addFlash('success', 'Le créneau a bien été édité !');

            return $this->redirectToRoute('booking_admin');
        }

        return $this->render('admin/shift/edit.html.twig', [
            'form' => $form->createView(),
            'shift' => $shift,
        ]);
    }

    /**
     * lock a bucket, used when the user click on the 'verouiller' button
     * on the bucket popup.
     *
     * @Route("/bucket/{id}/lock", name="bucket_lock_unlock", methods={"POST"})
     *
     * @Security("is_granted('ROLE_SHIFT_MANAGER')")
     */
    public function lockUnlockBucketAction(Request $request, Shift $shift, ShiftService $shift_service)
    {
        $this->denyAccessUnlessGranted(ShiftVoter::LOCK, $shift);

        $em = $this->getDoctrine()->getManager();

        $form = $this->createBucketLockUnlockForm($shift);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $lock = $form->get('lock')->getData() == 1;
            $bucket = $shift_service->getShiftBucketFromShift($shift);
            $current = $bucket->getFirst()->isLocked() == 1;
            if ($lock == $current) {
                $success = false;
                $message = 'Le créneau a déjà été ' . ($lock ? 'verrouillé' : 'déverrouillé');
            } else {
                foreach ($bucket->getShifts() as $s) {
                    $s->setLocked($lock);
                }
                $em->flush();
                $message = 'Le créneau a été ' . ($lock ? 'verrouillé' : 'déverrouillé');
                $success = true;
            }
        } else {
            $success = false;
            $message = "Une erreur s'est produite... Impossible de verrouiller/déverouiller le créneau. " . (string) $form->getErrors(true, false);
        }

        if ($request->isXmlHttpRequest()) {
            if ($success) {
                $card =  $this->get('twig')->render('admin/booking/_partial/bucket_card.html.twig', [
                    'bucket' => $bucket,
                    'start' => 6,
                    'end' => 22,
                ]);
                $modal = $this->forward('App\Controller\BookingController::showBucketForAdminAction', [
                    'bucket' => $bucket->getShiftWithMinId(),
                ])->getContent();

                return new JsonResponse(['message' => $message, 'card' => $card, 'modal' => $modal], 200);
            }

            return new JsonResponse(['message' => $message], 400);

        }
        $this->addFlash($success ? 'success' : 'error', $message);

        return $this->redirectToRoute('booking_admin');

    }

    /**
     * delete all shifts in bucket
     * (used when the user clicks on the 'supprimer' button in the bucket popup).
     *
     * @Route("/bucket/{id}", name="bucket_delete", methods={"DELETE"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function deleteBucketAction(Request $request, Shift $bucket, EventDispatcherInterface $event_dispatcher)
    {
        $em = $this->getDoctrine()->getManager();

        $form = $this->createBucketDeleteForm($bucket);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Shift[] $shifts */
            $shifts = $em->getRepository(Shift::class)->findBy([
                'job' => $bucket->getJob(),
                'start' => $bucket->getStart(),
                'end' => $bucket->getEnd(),
            ]);
            $count = 0;
            foreach ($shifts as $shift) {
                $beneficiary = $shift->getShifter();
                $event_dispatcher->dispatch(new ShiftDeletedEvent($shift, $beneficiary), ShiftDeletedEvent::NAME);
                $em->remove($shift);
                ++$count;
            }
            $em->flush();
            $success = true;
            $message = $count . (($count > 1) ? ' créneaux ont été supprimés' : ' créneau a été supprimé') . ' !';
        } else {
            $success = false;
            $message = "Une erreur s'est produite... Impossible de supprimer le créneau. " . (string) $form->getErrors(true, false);
        }
        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['message' => $message], $success ? 200 : 400);
        }
        $this->addFlash($success ? 'success' : 'error', $message);

        return $this->redirectToRoute('booking_admin');

    }

    /**
     * Creates a form to lock/unlock a bucket entity.
     *
     * @param Shift $bucket One shift of the bucket
     *
     * @return Form The form
     */
    private function createBucketLockUnlockForm(Shift $bucket)
    {
        return $this->get('form.factory')->createNamedBuilder('bucket_lock_unlock_form')
            ->setAction($this->generateUrl('bucket_lock_unlock', ['id' => $bucket->getId()]))
            ->add('lock', HiddenType::class, [
                'data'  => ($bucket->isLocked() ? 0 : 1),
            ])
            ->setMethod('POST')
            ->getForm()
        ;
    }

    /**
     * Creates a form to add a bucket (shift(s)).
     *
     * @param Shift $bucket One shift of the bucket
     *
     * @return Form The form
     */
    private function createBucketShiftAddForm(Shift $bucket)
    {
        return $this->get('form.factory')->createNamed(
            'bucket_shift_add_form',
            ShiftType::class,
            $bucket,
            [
                'action' => $this->generateUrl('shift_new'),
                'only_add_formation' => true,
            ]
        );
    }

    /**
     * Creates a form to delete a bucket entity.
     *
     * @param Shift $bucket One shift of the bucket
     *
     * @return Form The form
     */
    private function createBucketDeleteForm(Shift $bucket)
    {
        return $this->get('form.factory')->createNamedBuilder('bucket_delete_form')
            ->setAction($this->generateUrl('bucket_delete', ['id' => $bucket->getId()]))
            ->setMethod('DELETE')
            ->getForm()
        ;
    }

    /**
     * Creates a form to book a shift entity.
     * // TODO: how to avoid having same createShiftBookAdminForm in ShiftController ?
     *
     * @param Shift $shift The shift entity
     *
     * @return Form The form
     */
    private function createShiftBookAdminForm(Shift $shift)
    {
        $form = $this->get('form.factory')->createNamedBuilder('shift_book_forms_' . $shift->getId())
            ->setAction($this->generateUrl('shift_book_admin', ['id' => $shift->getId()]))
            ->add('shifter', AutocompleteBeneficiaryType::class, ['label' => 'Numéro d\'adhérent ou nom du membre', 'required' => true])
        ;

        if ($this->use_fly_and_fixed) {
            $form = $form->add('fixe', RadioChoiceType::class, [
                'choices'  => [
                    'Volant' => 0,
                    'Fixe' => 1,
                ],
                'data' => 0,
            ]);
        } else {
            $form = $form->add('fixe', HiddenType::class, [
                'data' => 0,
            ]);
        }

        return $form->getForm();
    }

    /**
     * Creates a form to delete a shift entity.
     * // TODO: how to avoid having same createShiftDeleteForm in ShiftController ?
     *
     * @param Shift $shift The shift entity
     *
     * @return Form The form
     */
    private function createShiftDeleteForm(Shift $shift)
    {
        return $this->get('form.factory')->createNamedBuilder('shift_delete_forms_' . $shift->getId())
            ->setAction($this->generateUrl('shift_delete', ['id' => $shift->getId()]))
            ->setMethod('DELETE')
            ->getForm()
        ;
    }

    /**
     * Creates a form to free a shift entity.
     * // TODO: how to avoid having similar createShiftFreeForm in ShiftController ?
     *
     * @param Shift $shift The shift entity
     */
    private function createShiftFreeForm(Shift $shift): FormInterface
    {
        return $this->createFormBuilder()
            ->setAction($this->generateUrl('shift_free', ['id' => $shift->getId()]))
            ->add('reason', TextareaType::class, ['required' => false, 'label' => 'Justification éventuelle', 'attr' => ['class' => 'materialize-textarea']])
            ->setMethod('POST')
            ->getForm()
        ;
    }

    /**
     * Creates a form to free a shift entity (admin side).
     * // TODO: how to avoid having same createShiftFreeAdminForm in ShiftController ?
     *
     * @param Shift $shift The shift entity
     *
     * @return Form The form
     */
    private function createShiftFreeAdminForm(Shift $shift)
    {
        return $this->get('form.factory')->createNamedBuilder('shift_free_forms_' . $shift->getId())
            ->setAction($this->generateUrl('shift_free_admin', ['id' => $shift->getId()]))
            ->add('reason', TextareaType::class, ['required' => false, 'label' => 'Justification éventuelle', 'attr' => ['class' => 'materialize-textarea']])
            ->setMethod('POST')
            ->getForm()
        ;
    }

    /**
     * Creates a form to validate / invalidate a shift entity.
     * // TODO: how to avoid having same createShiftValidateInvalidateAdminForm in ShiftController ?
     *
     * @param Shift $shift The shift entity
     *
     * @return Form The form
     */
    private function createShiftValidateInvalidateAdminForm(Shift $shift)
    {
        return $this->get('form.factory')->createNamedBuilder('shift_validate_invalidate_forms_' . $shift->getId())
            ->setAction($this->generateUrl('shift_validate_admin', ['id' => $shift->getId()]))
            ->add('validate', HiddenType::class, [
                'data' => ($shift->getWasCarriedOut() ? 0 : 1),
            ])
            ->setMethod('POST')
            ->getForm()
        ;
    }
}
