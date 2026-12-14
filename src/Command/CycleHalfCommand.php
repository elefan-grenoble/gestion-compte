<?php

namespace App\Command;

use App\Event\MemberCycleHalfEvent;
use App\Service\MembershipService;
use App\Service\WeekCycleService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use App\Entity\Membership;
use App\Entity\Shift;

class CycleHalfCommand extends Command
{
    private $em;
    private $params;
    private $membership_service;
    private $event_dispatcher;

    /** @var WeekCycleService */
    private $week_cycle_service;

    public function __construct(
        EntityManagerInterface $em,
        ContainerBagInterface $params,
        MembershipService $membership_service,
        EventDispatcherInterface $event_dispatcher,
        WeekCycleService $week_cycle_service
    ) {
        $this->em = $em;
        $this->params = $params;
        $this->event_dispatcher = $event_dispatcher;
        $this->membership_service = $membership_service;
        $this->week_cycle_service = $week_cycle_service;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setName('app:user:cycle_half')
            ->setDescription('Generate events on member half of cycle')
            // usefull for tests
            ->addOption('date', 'date', InputOption::VALUE_OPTIONAL, 'Date to execute (format yyyy-mm-dd. default is today)', '')
            ->setHelp('This command allows you to generate events for the members on the middle of their cycle')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $date = $input->getOption('date');
        if ($date) {
            $from = date_create_from_format('Y-m-d', $date);
            if (!$from || $from->format('Y-m-d') != $date) {
                $output->writeln('<fg=red;> wrong date format. Use Y-m-d </>');

                return 2;
            }
            $date = $from->setTime(0, 0, 0);
        } else {
            $today = new \DateTime('now');
            $today->setTime(0, 0, 0);
            $date = $today;
        }

        $output->writeln('<fg=green;>cycle start command for ' . $date->format('Y-m-d') . '</>');

        $cycle_type = $this->params->get('cycle_type');

        $members_with_half_cycle = $this->em->getRepository(Membership::class)->findWithHalfCyclePast($date, $cycle_type, $cycle_type === 'abcd' ? 28 : MembershipService::durationInDays($this->params->get('cycle_duration')), $this->week_cycle_service);
        $count = 0;
        foreach ($members_with_half_cycle as $member) {
            $current_cycle_start = $this->membership_service->getStartOfCycle($member, 0);
            $current_cycle_end = $this->membership_service->getEndOfCycle($member, 0);
            $currentCycleShifts = $this->em->getRepository(Shift::class)->findShiftsForMembership($member, $current_cycle_start, $current_cycle_end);
            $this->event_dispatcher->dispatch(new MemberCycleHalfEvent($member, $date, $currentCycleShifts), MemberCycleHalfEvent::NAME);
            $message = 'Generate ' . MemberCycleHalfEvent::NAME . ' event for member #' . $member->getMemberNumber();
            $output->writeln($message);
            ++$count;
        }

        $message = $count . ' event(s) created';
        $output->writeln($message);

        return 0;
    }
}
