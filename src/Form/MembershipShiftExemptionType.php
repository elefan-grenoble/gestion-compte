<?php

namespace App\Form;

use App\Service\WeekCycleService;
use App\Validator\Constraints\CycleBoundary;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\GreaterThan;

class MembershipShiftExemptionType extends AbstractType
{
    /** How far ahead the calendars offer days: four years. */
    private const WEEKS_AHEAD = 208;

    /** @var WeekCycleService */
    private $weekCycleService;

    public function __construct(WeekCycleService $weekCycleService)
    {
        $this->weekCycleService = $weekCycleService;
    }

    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder->add('shiftExemption', null, ['label' => 'Nature de l\'exemption'])
            ->add('description', TextareaType::class, ['label' => 'Commentaire', 'attr' => ['class' => 'materialize-textarea']])
            ->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
                $membershipShiftExemption = $event->getData();
                $form = $event->getForm();

                // checks if the MembershipShiftExamption object is "new"
                if (!$membershipShiftExemption || null === $membershipShiftExemption->getId()) {
                    $form->add('membership', AutocompleteMembershipType::class, [
                        'mapped' => false,
                        'label' => 'Membre',
                    ]);
                }
                $now = new \DateTime();
                // checks if the MembershipShiftExamption object is "new" or start date in future
                if (!$membershipShiftExemption || null === $membershipShiftExemption->getId() || ($membershipShiftExemption && $membershipShiftExemption->getStart() > $now)) {
                    // the first day of a cycle: the Monday of a week A
                    $form->add('start', DateType::class, ['html5' => false, 'widget' => 'single_text', 'label' => 'Début (premier jour du cycle)', 'attr' => $this->datepickerAttributes(0, 1),
                        'constraints' => [
                            new GreaterThan([
                                'value' => 'today',
                            ]),
                            new CycleBoundary(['boundary' => CycleBoundary::START]),
                        ]]);
                } else {
                    $form->add('start', DateType::class, ['html5' => false, 'widget' => 'single_text', 'label' => 'Début (premier jour du cycle)', 'disabled' => true]);
                }
                // checks if the MembershipShiftExamption object is "new" or end date in future
                if (!$membershipShiftExemption || null === $membershipShiftExemption->getId() || $membershipShiftExemption->getEnd() > $now) {
                    // the last day of a cycle: the Sunday of a week D
                    $form->add('end', DateType::class, ['html5' => false, 'widget' => 'single_text', 'label' => 'Fin (dernier jour du cycle)', 'attr' => $this->datepickerAttributes(3, 7),
                        'constraints' => [
                            new GreaterThan([
                                'propertyPath' => 'parent.all[start].data',
                            ]),
                            new CycleBoundary(['boundary' => CycleBoundary::END]),
                        ]]);
                } else {
                    $form->add('end', DateType::class, ['html5' => false, 'widget' => 'single_text', 'label' => 'Fin (dernier jour du cycle)', 'disabled' => true]);
                }
            })
        ;

    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => 'App\Entity\MembershipShiftExemption',
        ]);
    }

    public function getBlockPrefix()
    {
        return 'app_membershipshiftexemption';
    }

    /**
     * Attributes of a date field with a calendar. An exemption covers whole
     * cycles: the calendar only offers the days listed in data-allowed-days
     * (Y-m-d, JSON), computed by WeekCycleService. The server checks the same
     * rule for a form sent without the calendar: the CycleBoundary constraint
     * of the two dates.
     *
     * @param int $weekIndex  0 for week A through 3 for week D
     * @param int $isoWeekday 1 for Monday through 7 for Sunday
     *
     * @return array<string, string>
     */
    private function datepickerAttributes(int $weekIndex, int $isoWeekday): array
    {
        $days = $this->weekCycleService->getDaysOfCycleWeek($weekIndex, $isoWeekday, new \DateTimeImmutable('today'), self::WEEKS_AHEAD);

        return ['class' => 'datepicker', 'data-allowed-days' => json_encode($days)];
    }
}
