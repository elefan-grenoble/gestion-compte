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

    /** @var string */
    private $cycleType;

    public function __construct(WeekCycleService $weekCycleService, string $cycle_type)
    {
        $this->weekCycleService = $weekCycleService;
        $this->cycleType = $cycle_type;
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
                            ...$this->cycleBoundary(CycleBoundary::START),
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
                            ...$this->cycleBoundary(CycleBoundary::END),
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
     * Attributes of a date field with a calendar. With the ABCD cycle, an
     * exemption covers whole cycles: the calendar only offers the days listed
     * in data-allowed-days (Y-m-d, JSON), computed by WeekCycleService, and
     * the server checks the same rule (see cycleBoundary()). With the other
     * cycle types, each membership has its own cycle, counted from its first
     * shift: no day is the first or the last of a cycle for everyone, and
     * every day can be picked.
     *
     * @param int $weekIndex  0 for week A through 3 for week D
     * @param int $isoWeekday 1 for Monday through 7 for Sunday
     *
     * @return array<string, string>
     */
    private function datepickerAttributes(int $weekIndex, int $isoWeekday): array
    {
        $attributes = ['class' => 'datepicker'];
        if ('abcd' === $this->cycleType) {
            $days = $this->weekCycleService->getDaysOfCycleWeek($weekIndex, $isoWeekday, new \DateTimeImmutable('today'), self::WEEKS_AHEAD);
            $attributes['data-allowed-days'] = json_encode($days);
        }

        return $attributes;
    }

    /**
     * With the ABCD cycle, the constraint that checks on the server the rule
     * of the calendar, for a form sent without it; no constraint otherwise.
     *
     * @param string $boundary CycleBoundary::START or CycleBoundary::END
     *
     * @return CycleBoundary[]
     */
    private function cycleBoundary(string $boundary): array
    {
        return 'abcd' === $this->cycleType ? [new CycleBoundary(['boundary' => $boundary])] : [];
    }
}
