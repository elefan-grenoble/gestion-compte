<?php

// src/App/Command/AmbassadorShiftTimeLogCommand.php

namespace App\Command;

use App\Mail\AutomaticMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use App\Entity\DynamicContent;
use App\Entity\Membership;
use Twig\Environment;

class AmbassadorShiftTimeLogCommand extends Command
{
    private $em;
    private $params;
    private $twig;

    /** @var AutomaticMailer */
    private $automaticMailer;

    public function __construct(
        EntityManagerInterface $em,
        ContainerBagInterface $params,
        Environment $twig,
        AutomaticMailer $automaticMailer
    ) {
        $this->em = $em;
        $this->params = $params;
        $this->twig = $twig;
        $this->automaticMailer = $automaticMailer;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setName('app:shift:send_late_shifters')
            ->setDescription('Send shifters which are too late')
            ->setHelp('This command allows you to send alerts for shifters that are too late')
            ->addOption('emails', null, InputOption::VALUE_OPTIONAL, 'Email recipients (comma separated)')
            ->addOption('emailTemplate', null, InputOption::VALUE_OPTIONAL, 'Template used in email alerts', 'SHIFT_LATE_ALERT_EMAIL')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $locale = $this->params->get('locale');
        setlocale(LC_TIME, $locale);
        $email_template = $input->getOption('emailTemplate');

        $time_after_which_members_are_late_with_shifts = $this->params->get('time_after_which_members_are_late_with_shifts');

        $alerts = $this->em->getRepository(Membership::class)
            ->findLateShifters($time_after_which_members_are_late_with_shifts)
        ;
        $nbAlerts = count($alerts);
        if ($nbAlerts > 0) {
            $output->writeln('<fg=cyan;>Found ' . $nbAlerts . ' alerts to send</>');
            $this->sendAlertsByEmail($input, $output, $alerts, $email_template);
        } else {
            $output->writeln('<fg=cyan;>No shift alert to send</>');
        }

        return 0;
    }

    private function sendAlertsByEmail(InputInterface $input, OutputInterface $output, $alerts, $template)
    {
        $recipients = $input->getOption('emails') ? explode(',', $input->getOption('emails')) : null;
        if ($recipients) {
            $subject = '[ALERTE RETARDS] Membres en retard de créneaux';
            $shiftEmail = $this->params->get('emails.shift');

            $dynamicContent = $this->em->getRepository(DynamicContent::class)->findOneByCode($template);

            // the editable text (Contenus) of the alert, if the coop wrote one
            $template = $dynamicContent ? $this->twig->createTemplate($dynamicContent->getContent()) : null;

            $email = (new Email())
                ->subject($subject)
                ->from(new Address($shiftEmail['address'], $shiftEmail['from_name']))
                ->to(...$recipients)
            ;
            if ($this->automaticMailer->send('shift-late-alerts', $email, ['membership_late_alerts' => $alerts], $template)) {
                $output->writeln('<fg=cyan;>Email(s) sent</>');
            } else {
                $output->writeln('<fg=yellow;>Mail disabled in the admin, not sent</>');
            }
        }
    }
}
