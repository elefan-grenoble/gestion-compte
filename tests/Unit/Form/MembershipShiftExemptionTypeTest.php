<?php

namespace App\Tests\Unit\Form;

use App\Entity\MembershipShiftExemption;
use App\Form\AutocompleteMembershipType;
use App\Form\DataTransformer\MembershipToStringTransformer;
use App\Form\MembershipShiftExemptionType;
use App\Service\WeekCycleService;
use App\Validator\Constraints\CycleBoundary;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

/**
 * A shift exemption covers whole cycles. The form tells the calendars of its
 * two dates which days can be picked: the browser computes no week of the
 * cycle, WeekCycleService does.
 *
 * @internal
 *
 * @covers \App\Form\MembershipShiftExemptionType
 */
class MembershipShiftExemptionTypeTest extends TestCase
{
    public function testTheCalendarsOfferTheFirstAndTheLastDaysOfTheComingCycles(): void
    {
        $service = new WeekCycleService('2026-12-28');
        $today = new \DateTimeImmutable('today');

        $view = $this->createForm($service, 'abcd')->createView();

        $this->assertSame('datepicker', $view['start']->vars['attr']['class']);
        // every Monday of a week A, then every Sunday of a week D, over four years
        $this->assertSame($service->getDaysOfCycleWeek(0, 1, $today, 208), json_decode($view['start']->vars['attr']['data-allowed-days']));
        $this->assertSame($service->getDaysOfCycleWeek(3, 7, $today, 208), json_decode($view['end']->vars['attr']['data-allowed-days']));
        $this->assertCount(52, json_decode($view['start']->vars['attr']['data-allowed-days']));
    }

    /**
     * A form sent without the calendar: the server checks the rule the
     * calendars show.
     */
    public function testTheServerChecksTheDaysTheCalendarsOffer(): void
    {
        $form = $this->createForm(new WeekCycleService('2026-12-28'), 'abcd');

        $this->assertSame([CycleBoundary::START], $this->boundaries($form->get('start')));
        $this->assertSame([CycleBoundary::END], $this->boundaries($form->get('end')));
    }

    /**
     * Each membership has its own cycle, counted from its first shift: no day
     * is the first or the last day of a cycle for everyone.
     *
     * @dataProvider otherCycleTypesProvider
     */
    public function testWithTheCyclesOfEachMembershipEveryDayCanBePicked(string $cycleType): void
    {
        $form = $this->createForm(new WeekCycleService('2026-12-28'), $cycleType);
        $view = $form->createView();

        $this->assertSame(['class' => 'datepicker'], $view['start']->vars['attr']);
        $this->assertSame(['class' => 'datepicker'], $view['end']->vars['attr']);
        $this->assertSame([], $this->boundaries($form->get('start')));
        $this->assertSame([], $this->boundaries($form->get('end')));
    }

    public function otherCycleTypesProvider(): array
    {
        return [
            'no cycle type' => [''],
            'anything but abcd' => ['membership'],
        ];
    }

    /**
     * @return string[] the boundary of each CycleBoundary constraint of the field
     */
    private function boundaries(FormInterface $field): array
    {
        $boundaries = [];
        foreach ($field->getConfig()->getOption('constraints') as $constraint) {
            if ($constraint instanceof CycleBoundary) {
                $boundaries[] = $constraint->boundary;
            }
        }

        return $boundaries;
    }

    private function createForm(WeekCycleService $service, string $cycleType): FormInterface
    {
        $transformer = new MembershipToStringTransformer($this->createMock(EntityManagerInterface::class));

        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addType(new MembershipShiftExemptionType($service, $cycleType))
            ->addType(new AutocompleteMembershipType($transformer))
            ->getFormFactory()
            ->create(MembershipShiftExemptionType::class, new MembershipShiftExemption())
        ;
    }
}
