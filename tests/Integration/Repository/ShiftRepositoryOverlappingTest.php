<?php

namespace App\Tests\Integration\Repository;

use App\Entity\Beneficiary;
use App\Entity\Job;
use App\Entity\Shift;
use App\Repository\ShiftRepository;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\PersistsEntities;
use Doctrine\DBAL\Logging\DebugStack;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * ShiftRepository::findOverlappingPaginated(), the query behind the shifts API:
 * which shifts a period selects, how a page is cut, and that reading them
 * does not cost a query per shift.
 *
 * The shifts are placed in a distant year, so that those of the fixtures
 * never fall in the periods asked for.
 *
 * @internal
 */
class ShiftRepositoryOverlappingTest extends KernelTestCase
{
    use PersistsEntities;

    private const DAY = '2031-03-10';

    public function testAShiftEndingWhenThePeriodStartsOrStartingWhenItEndsIsLeftOut(): void
    {
        $before = $this->aShift('06:00', 180); // 06:00-09:00
        $overlappingStart = $this->aShift('08:00', 120); // 08:00-10:00
        $inside = $this->aShift('10:00', 60); // 10:00-11:00
        $overlappingEnd = $this->aShift('10:30', 120); // 10:30-12:30
        $after = $this->aShift('11:00', 60); // 11:00-12:00, starts when the period ends
        $around = $this->aShift('00:00', 1440); // the whole day

        $shifts = $this->find('09:00', '11:00');

        $this->assertSame(
            $this->ids($around, $overlappingStart, $inside, $overlappingEnd),
            $this->ids(...$shifts),
            'Sorted by start; the shift ending at 09:00 and the one starting at 11:00 are outside [09:00, 11:00['
        );
        $this->assertNotContains($before->getId(), $this->ids(...$shifts));
        $this->assertNotContains($after->getId(), $this->ids(...$shifts));
    }

    public function testShiftsStartingTogetherAreSortedById(): void
    {
        $first = $this->aShift('09:00');
        $second = $this->aShift('09:00');

        $this->assertSame($this->ids($first, $second), $this->ids(...$this->find('09:00', '12:00')));
    }

    public function testTheTotalCountsTheWholeSelectionWhateverThePage(): void
    {
        $shifts = [$this->aShift('08:00', 60), $this->aShift('09:00', 60), $this->aShift('10:00', 60)];

        $page = $this->repository()->findOverlappingPaginated(
            $this->onDay('00:00'),
            $this->onDay('23:59'),
            ShiftRepository::FILTER_ALL,
            null,
            null,
            2,
            1
        );

        $this->assertCount(3, $page, 'count() is the total of the selection');
        $this->assertSame($this->ids($shifts[1], $shifts[2]), $this->ids(...$page), 'but only the page is iterated');
    }

    public function testTheFiltersNarrowTheSelection(): void
    {
        $holder = $this->aBeneficiary();
        $other = $this->aBeneficiary();
        $free = $this->aShift('08:00', 60);
        $held = $this->aShift('09:00', 60, $holder);
        $heldByOther = $this->aShift('10:00', 60, $other);

        $this->assertSame($this->ids($free), $this->ids(...$this->find('00:00', '23:59', ShiftRepository::FILTER_FREE)));
        $this->assertSame($this->ids($held, $heldByOther), $this->ids(...$this->find('00:00', '23:59', ShiftRepository::FILTER_BOOKED)));
        $this->assertSame($this->ids($held), $this->ids(...$this->find('00:00', '23:59', ShiftRepository::FILTER_ALL, null, $holder->getId())));
        $this->assertSame($this->ids($heldByOther), $this->ids(...$this->find('00:00', '23:59', ShiftRepository::FILTER_ALL, $heldByOther->getJob()->getId())));
    }

    /**
     * The API reads the job, formation, shifter and membership of every shift
     * it lists: they are loaded by the query itself.
     */
    public function testReadingWhatTheApiShowsCostsASingleQuery(): void
    {
        $this->aShift('08:00', 60, $this->aBeneficiary());
        $this->aShift('09:00', 60, $this->aBeneficiary());
        $this->aShift('10:00', 60, $this->aBeneficiary());
        $em = static::entityManager();
        $em->clear();
        $queries = new DebugStack();
        $em->getConnection()->getConfiguration()->setSQLLogger($queries);

        $names = [];
        foreach ($this->find('00:00', '23:59') as $shift) {
            $names[] = [
                $shift->getJob()->getName(),
                $shift->getFormation() ? $shift->getFormation()->getName() : null,
                $shift->getShifter()->getFirstname(),
                $shift->getShifter()->getMembership()->getMemberNumber(),
            ];
        }
        $em->getConnection()->getConfiguration()->setSQLLogger(null);

        $this->assertCount(3, $names);
        $this->assertCount(1, $queries->queries, 'One query for the page, not one per shift');
    }

    private function repository(): ShiftRepository
    {
        return static::entityManager()->getRepository(Shift::class);
    }

    /**
     * @return Shift[]
     */
    private function find(string $from, string $to, string $filter = ShiftRepository::FILTER_ALL, ?int $jobId = null, ?int $beneficiaryId = null): array
    {
        $page = $this->repository()->findOverlappingPaginated($this->onDay($from), $this->onDay($to), $filter, $jobId, $beneficiaryId);

        return iterator_to_array($page, false);
    }

    private function onDay(string $time): \DateTime
    {
        return new \DateTime(self::DAY . ' ' . $time);
    }

    private function aBeneficiary(): Beneficiary
    {
        return static::persist(MembershipBuilder::aMembership()->build())->getMainBeneficiary();
    }

    private function aShift(string $time, int $minutes = 120, ?Beneficiary $shifter = null, ?Job $job = null): Shift
    {
        $builder = ShiftBuilder::aShift()->startingAt($this->onDay($time))->lasting($minutes);
        if (null !== $shifter) {
            $builder->bookedBy($shifter);
        }
        if (null !== $job) {
            $builder->forJob($job);
        }
        $shift = $builder->build();
        static::persist($shift->getJob(), $shift);

        return $shift;
    }

    /**
     * @return int[]
     */
    private function ids(Shift ...$shifts): array
    {
        return array_map(function (Shift $shift) {
            return $shift->getId();
        }, $shifts);
    }
}
