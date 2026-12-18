<?php

namespace App\Tests\Unit\Form;

use App\Entity\MembershipShiftExemption;
use App\Form\AutocompleteMembershipType;
use App\Form\DataTransformer\MembershipToStringTransformer;
use App\Form\MembershipShiftExemptionType;
use App\Service\WeekCycleService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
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

        $view = $this->createView($service);

        $this->assertSame('datepicker', $view['start']->vars['attr']['class']);
        // every Monday of a week A, then every Sunday of a week D, over four years
        $this->assertSame($service->getDaysOfCycleWeek(0, 1, $today, 208), json_decode($view['start']->vars['attr']['data-allowed-days']));
        $this->assertSame($service->getDaysOfCycleWeek(3, 7, $today, 208), json_decode($view['end']->vars['attr']['data-allowed-days']));
        $this->assertCount(52, json_decode($view['start']->vars['attr']['data-allowed-days']));
    }

    private function createView(WeekCycleService $service): FormView
    {
        $transformer = new MembershipToStringTransformer($this->createMock(EntityManagerInterface::class));

        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addType(new MembershipShiftExemptionType($service))
            ->addType(new AutocompleteMembershipType($transformer))
            ->getFormFactory()
            ->create(MembershipShiftExemptionType::class, new MembershipShiftExemption())
            ->createView()
        ;
    }
}
