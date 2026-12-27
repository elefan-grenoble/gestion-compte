<?php

namespace App\Tests\Integration;

use App\Entity\Job;
use App\Entity\Shift;
use App\Repository\ShiftRepository;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\ShiftBuilder;
use App\Tests\Support\PersistsEntities;
use Doctrine\DBAL\Logging\DebugStack;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The query behind the occupancy page ("créneaux en souffrance").
 *
 * Dates are far in the future (2031-03-03 is a Monday) so that the rows other
 * tests or the fixtures may have left do not interfere.
 *
 * @internal
 */
class ShiftOccupancyRowsTest extends KernelTestCase
{
    use PersistsEntities;

    protected function setUp(): void
    {
        static::bootKernel();
    }

    public function testItGivesTheShiftsStartingInThePeriodSortedByStart(): void
    {
        $job = $this->aJob();
        $this->aShift('2031-03-04 09:00', $job);
        $this->aShift('2031-03-03 00:00', $job); // first minute of the period
        $this->aShift('2031-03-02 22:00', $job); // starts before the period, ends in it
        $this->aShift('2031-03-04 23:00', $job); // starts in the period, ends after it
        $this->aShift('2031-03-05 00:00', $job); // the end of the period is excluded

        $rows = $this->shiftRepository()->findOccupancyRows(new \DateTimeImmutable('2031-03-03'), new \DateTimeImmutable('2031-03-05'));

        $this->assertEquals(
            [new \DateTime('2031-03-03 00:00'), new \DateTime('2031-03-04 09:00'), new \DateTime('2031-03-04 23:00')],
            array_column($rows, 'start')
        );
        $this->assertEquals(new \DateTime('2031-03-05 02:00'), $rows[2]['end']);
    }

    public function testARowTellsTheJobWhetherTheShiftIsHeldAndWhetherItIsLocked(): void
    {
        $job = $this->aJob();
        $shifter = static::persist(MembershipBuilder::aMembership()->build())->getMainBeneficiary();
        $this->aShift('2031-03-03 09:00', $job, ShiftBuilder::aShift()->bookedBy($shifter));
        $this->aShift('2031-03-03 10:00', $job);
        $this->aShift('2031-03-03 11:00', $job, ShiftBuilder::aShift()->locked());

        $rows = $this->shiftRepository()->findOccupancyRows(new \DateTime('2031-03-03'), new \DateTime('2031-03-04'));

        $this->assertSame(
            [
                ['jobId' => $job->getId(), 'jobName' => $job->getName(), 'shifterId' => $shifter->getId(), 'locked' => false],
                ['jobId' => $job->getId(), 'jobName' => $job->getName(), 'shifterId' => null, 'locked' => false],
                ['jobId' => $job->getId(), 'jobName' => $job->getName(), 'shifterId' => null, 'locked' => true],
            ],
            array_map(static function (array $row): array {
                unset($row['start'], $row['end']);

                return $row;
            }, $rows)
        );
    }

    public function testTheShiftsOfADisabledJobAreLeftOut(): void
    {
        $enabled = $this->aJob();
        $disabled = $this->aJob('occupancy-disabled-job');
        $disabled->setEnabled(false);
        static::persist($disabled);
        $this->aShift('2031-03-03 09:00', $enabled);
        $this->aShift('2031-03-03 10:00', $disabled);

        $rows = $this->shiftRepository()->findOccupancyRows(new \DateTime('2031-03-03'), new \DateTime('2031-03-04'));

        $this->assertSame([$enabled->getId()], array_column($rows, 'jobId'));
    }

    /**
     * No name can leak from rows that do not hold any, and no entity is
     * loaded: one query, however many shifts and shifters.
     */
    public function testItRunsOneQueryAndGivesNothingElseAboutTheShifter(): void
    {
        $job = $this->aJob();
        for ($i = 0; $i < 3; ++$i) {
            $shifter = static::persist(MembershipBuilder::aMembership()->build())->getMainBeneficiary();
            $this->aShift('2031-03-03 09:00', $job, ShiftBuilder::aShift()->bookedBy($shifter));
        }
        $em = static::entityManager();
        $em->clear();

        $logger = new DebugStack();
        $configuration = $em->getConnection()->getConfiguration();
        $previous = $configuration->getSQLLogger();
        $configuration->setSQLLogger($logger);

        try {
            $rows = $this->shiftRepository()->findOccupancyRows(new \DateTime('2031-03-03'), new \DateTime('2031-03-04'));
        } finally {
            $configuration->setSQLLogger($previous);
        }

        $this->assertCount(3, $rows);
        $this->assertCount(1, $logger->queries);
        $this->assertSame(['start', 'end', 'jobId', 'jobName', 'shifterId', 'locked'], array_keys($rows[0]));
        $this->assertSame(0, $em->getUnitOfWork()->size(), 'No entity is loaded.');
    }

    private function shiftRepository(): ShiftRepository
    {
        return static::entityManager()->getRepository(Shift::class);
    }

    private function aJob(string $name = 'occupancy-job'): Job
    {
        $job = new Job();
        $job->setName($name);
        $job->setColor('#cccccc');
        $job->setMinShifterAlert(2);
        $job->setEnabled(true);

        return static::persist($job);
    }

    private function aShift(string $start, Job $job, ?ShiftBuilder $builder = null): Shift
    {
        return static::persist(
            ($builder ?? ShiftBuilder::aShift())->startingAt(new \DateTime($start))->forJob($job)->build()
        );
    }
}
