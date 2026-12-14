<?php

namespace App\Command;

use App\Entity\Beneficiary;
use App\Entity\Shift;
use App\Event\ShiftDeletedEvent;
use App\Service\WeekCycleService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Brings the shifts already generated in line with WEEK_CYCLE_REFERENCE_MONDAY.
 *
 * Shifts are generated in advance (27 days with the provided crontab) with
 * the week of the cycle of their day. Setting a reference Monday changes the
 * week of the days after it: the shifts already generated for those days hold
 * the positions of another week. This command deletes them and generates the
 * right ones, like app:shift:generate would have done.
 *
 * Only the shifts nobody chose are deleted: free, pre-reserved for their
 * former shifter, or booked by the generation for the fixed shifter of their
 * position. A shift a member booked themselves is listed, never deleted.
 * Without --force, nothing is changed.
 */
class ShiftReconcileWeekCycleCommand extends Command
{
    /** @var EntityManagerInterface */
    private $em;

    /** @var ContainerBagInterface */
    private $params;

    /** @var EventDispatcherInterface */
    private $event_dispatcher;

    /** @var WeekCycleService */
    private $week_cycle_service;

    public function __construct(
        EntityManagerInterface $em,
        ContainerBagInterface $params,
        EventDispatcherInterface $event_dispatcher,
        WeekCycleService $week_cycle_service
    ) {
        $this->em = $em;
        $this->params = $params;
        $this->event_dispatcher = $event_dispatcher;
        $this->week_cycle_service = $week_cycle_service;

        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('app:shift:reconcile-week-cycle')
            ->setDescription('Regenerate the shifts already generated with the wrong week of the cycle (WEEK_CYCLE_REFERENCE_MONDAY)')
            ->setHelp('Lists the shifts generated with another week of the cycle than the one of their day since WEEK_CYCLE_REFERENCE_MONDAY. With --force, deletes those nobody booked (or booked by the generation for their fixed shifter, who is told by e-mail unless --no-mail) and generates the right ones. Shifts booked by a member are only listed.')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Apply the changes (default: only list them)')
            ->addOption('no-mail', null, InputOption::VALUE_NONE, 'Do not send the "shift deleted" e-mail to the fixed shifters (to tell them another way)')
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'Only the shifts from this day (format yyyy-mm-dd, default: now)', '')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ('abcd' !== $this->params->get('cycle_type')) {
            $output->writeln('<fg=red;>CYCLE_TYPE n\'est pas abcd : rien à faire.</>');

            return 1;
        }

        $reference = $this->week_cycle_service->getReferenceMonday();
        if (!$reference) {
            $output->writeln('<fg=red;>WEEK_CYCLE_REFERENCE_MONDAY n\'est pas configuré (ou n\'est pas un lundi) : rien à faire.</>');

            return 1;
        }

        $date = $input->getOption('date');
        if ($date) {
            $from = \DateTime::createFromFormat('!Y-m-d', $date);
            if (!$from || $from->format('Y-m-d') !== $date) {
                $output->writeln('<fg=red;> wrong date format. Use Y-m-d </>');

                return 2;
            }
        } else {
            // past shifts are history: never touched
            $from = new \DateTime('now');
        }
        $referenceMonday = new \DateTime($reference->format('Y-m-d'));
        if ($from < $referenceMonday) {
            $from = $referenceMonday;
        }

        $force = $input->getOption('force');
        $output->writeln('<fg=green;>Semaine du cycle des créneaux générés depuis le ' . $from->format('Y-m-d H:i') . ' (lundi de référence : ' . $reference->format('Y-m-d') . ')' . ($force ? '' : ', simulation') . '</>');

        /** @var Shift[] $shifts */
        $shifts = $this->em->getRepository(Shift::class)->createQueryBuilder('s')
            ->innerJoin('s.position', 'p')
            ->addSelect('p')
            ->where('s.start >= :from')
            ->setParameter('from', $from)
            ->orderBy('s.start')
            ->addOrderBy('s.id')
            ->getQuery()
            ->getResult()
        ;

        $toDelete = [];
        $kept = [];
        foreach ($shifts as $shift) {
            $letter = $this->week_cycle_service->getWeekCycleLetter($shift->getStart());
            if (self::weekCycleOf($shift) === $letter) {
                continue;
            }
            if ($this->bookedByAMember($shift)) {
                $kept[] = $shift;
            } else {
                $toDelete[] = $shift;
            }
        }

        // every day with a wrong shift is regenerated, the ones only kept included
        $days = [];
        foreach (array_merge($toDelete, $kept) as $shift) {
            $days[$shift->getStart()->format('Y-m-d')] = [];
        }
        ksort($days);
        foreach ($toDelete as $shift) {
            $days[$shift->getStart()->format('Y-m-d')][] = $shift;
        }
        foreach ($days as $day => $dayShifts) {
            if (!$dayShifts) {
                continue;
            }
            $output->writeln(sprintf(
                '%s (semaine %s) : %d créneau(x) de la semaine %s à remplacer, dont %d pris par leur fixe',
                $day,
                $this->week_cycle_service->getWeekCycleLetter($dayShifts[0]->getStart()),
                count($dayShifts),
                implode(', ', array_unique(array_map([self::class, 'weekCycleOf'], $dayShifts))),
                count(array_filter($dayShifts, static function (Shift $shift) {
                    return null !== $shift->getShifter();
                }))
            ));
        }
        foreach ($kept as $shift) {
            $output->writeln(sprintf(
                '<fg=yellow;>Gardé, à traiter à la main : créneau #%d %s %s (semaine %s), réservé par %s</>',
                $shift->getId(),
                $shift->getJob()->getName(),
                $shift->getStart()->format('Y-m-d H:i'),
                self::weekCycleOf($shift),
                $shift->getShifter()->getDisplayNameWithMemberNumber()
            ));
        }
        $output->writeln(sprintf('%d créneau(x) à remplacer, %d gardé(s)', count($toDelete), count($kept)));

        if (!$force) {
            $output->writeln('Simulation : rien n\'a été modifié. Relancer avec --force pour appliquer.');

            return 0;
        }

        $noMail = $input->getOption('no-mail');
        foreach ($toDelete as $shift) {
            if ($noMail) {
                // what the time log listener does on deletion, without the e-mail
                $member = $shift->getShifter() ? $shift->getShifter()->getMembership() : null;
                foreach ($shift->getTimeLogs() as $log) {
                    if ($member && $log->getMembership() == $member) {
                        $this->em->remove($log);
                    }
                }
            } else {
                // the usual deletion: e-mail to the fixed shifter, time log cleanup
                // (the listeners subscribe to the event name, the second argument of the Symfony 4.4 dispatcher)
                // @phpstan-ignore-next-line
                $this->event_dispatcher->dispatch(new ShiftDeletedEvent($shift, $shift->getShifter()), ShiftDeletedEvent::NAME);
            }
            $this->em->remove($shift);
        }
        $this->em->flush();

        foreach (array_keys($days) as $day) {
            $next = (new \DateTime($day))->modify('+1 day')->format('Y-m-d');
            $status = $this->getApplication()->find('app:shift:generate')->run(new ArrayInput(['date' => $day, '--to' => $next]), $output);
            if (0 !== $status) {
                $output->writeln('<fg=red;>La génération du ' . $day . ' a échoué.</>');

                return 1;
            }
        }

        $output->writeln(sprintf('<fg=green;>%d créneau(x) supprimé(s), %d jour(s) régénéré(s)</>', count($toDelete), count($days)));
        if ($kept) {
            $output->writeln(sprintf('<fg=yellow;>%d créneau(x) réservé(s) par un membre gardé(s) : voir la liste ci-dessus.</>', count($kept)));
        }

        return 0;
    }

    /**
     * A member chose this shift: booked, and not by the generation for the
     * fixed shifter of its position.
     */
    private function bookedByAMember(Shift $shift): bool
    {
        $shifter = $shift->getShifter();
        if (null === $shifter) {
            return false;
        }

        /** @var null|Beneficiary $fixedShifter */
        $fixedShifter = $shift->getPosition()->getShifter();

        return !($shift->isFixe() && null !== $fixedShifter && $fixedShifter->getId() === $shifter->getId());
    }

    /**
     * Week of the cycle of the position the shift was generated from.
     */
    private static function weekCycleOf(Shift $shift): string
    {
        /** @var null|string $weekCycle PeriodPosition::getWeekCycle() is documented as an array: it is the letter */
        $weekCycle = $shift->getPosition()->getWeekCycle();

        return (string) $weekCycle;
    }
}
