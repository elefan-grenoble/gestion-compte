<?php

namespace App\Tests\Integration;

use App\Entity\Membership;
use App\Entity\Shift;
use App\Repository\ShiftRepository;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\PersistsEntities;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The home page of a member and the member file show the shifts by cycle:
 * 0 is the current one, -1 the previous one, 1 the next one.
 *
 * The cycles come from the service that computes them for the pages, around
 * the day the test runs: the first and the last day of each of them must fall
 * in the right group, whether or not a change of time lies in between.
 *
 * @internal
 */
class ShiftsByCycleTest extends KernelTestCase
{
    use PersistsEntities;

    protected function setUp(): void
    {
        static::bootKernel();
    }

    /**
     * @dataProvider firstCycleShownProvider
     */
    public function testTheFirstAndLastDaysOfACycleAreShownInIt(int $firstCycle): void
    {
        $member = static::persist(MembershipBuilder::aMembership()->build());
        $service = static::$kernel->getContainer()->get('membership_service');

        $expected = [];
        for ($cycle = $firstCycle; $cycle <= 1; ++$cycle) {
            $expected[$cycle] = [
                $this->aShiftOf($member, $service->getStartOfCycle($member, $cycle)->modify('08:00')),
                $this->aShiftOf($member, $service->getEndOfCycle($member, $cycle)->modify('19:00')),
            ];
        }

        $this->assertSame($expected, $this->shiftsByCycleOf($member, $firstCycle));
    }

    public function firstCycleShownProvider(): array
    {
        return [
            'member file: from the previous cycle' => [-1],
            'home page: from three cycles ago' => [-3],
        ];
    }

    /**
     * The home page has a title for the current and the next cycles, whatever
     * is booked: the pages expect a group for each cycle.
     */
    public function testACycleWithoutShiftIsAnEmptyGroup(): void
    {
        $member = static::persist(MembershipBuilder::aMembership()->build());

        $this->assertSame([-1 => [], 0 => [], 1 => []], $this->shiftsByCycleOf($member, -1));
    }

    /**
     * @return array<int, int[]> ids of the shifts by cycle, from the given cycle to the next one
     */
    private function shiftsByCycleOf(Membership $member, int $firstCycle): array
    {
        $service = static::$kernel->getContainer()->get('membership_service');
        static::entityManager()->clear();

        /** @var ShiftRepository $repository */
        $repository = static::entityManager()->getRepository(Shift::class);
        $shiftsByCycle = $repository->findShiftsByCycles(
            static::entityManager()->find(Membership::class, $member->getId()),
            $service->getStartOfCycle($member, $firstCycle),
            $service->getEndOfCycle($member, 1)
        );

        return array_map(static function (array $shifts): array {
            return array_map(static function (Shift $shift): int {
                return $shift->getId();
            }, $shifts);
        }, $shiftsByCycle);
    }

    private function aShiftOf(Membership $member, \DateTime $start): int
    {
        $shift = ShiftBuilder::aShift()->startingAt($start)->bookedBy($member->getMainBeneficiary())->build();
        static::persist($shift->getJob(), $shift);

        return $shift->getId();
    }
}
