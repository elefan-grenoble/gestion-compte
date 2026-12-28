<?php

// src/App/Command/ShiftGenerateCommand.php

namespace App\Command;

use App\Service\MailerService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use App\Entity\Membership;
use App\Entity\User;
use App\Mail\MailMetadata;

class SendMassMailCommand extends Command
{
    private $em;
    private $params;
    private $mailer_service;
    private $mailer;

    public function __construct(
        EntityManagerInterface $em,
        ContainerBagInterface $params,
        MailerService $mailer_service,
        MailerInterface $mailer
    ) {
        $this->em = $em;
        $this->params = $params;
        $this->mailer_service = $mailer_service;
        $this->mailer = $mailer;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setName('app:user:mass_mail')
            ->setDescription('Send email to members')
            ->setHelp('This command send a file as an html email to all active member')
            ->addArgument('from', InputArgument::REQUIRED, 'L\'expéditeur')
            ->addArgument('subject', InputArgument::REQUIRED, 'Le sujet')
            ->addArgument('file', InputArgument::REQUIRED, 'Le fichier html')
            ->addOption('tolerance', 't', InputOption::VALUE_OPTIONAL, 'Tolerance des adhésions expirées en jours', 0)
            ->addOption('bat', 'bat', InputOption::VALUE_OPTIONAL, 'Email test', '')
            ->addOption('frozen', 'f', InputOption::VALUE_NONE, 'Include frozen accounts')
            ->addOption('exclude_non_member', 'enm', InputOption::VALUE_NONE, 'Exclude non member (included by default)')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $from_email = $input->getArgument('from');
        $subject = $input->getArgument('subject');
        $file = $input->getArgument('file');
        $test_email = $input->getOption('bat');
        $tolerance = filter_var($input->getOption('tolerance'), FILTER_VALIDATE_INT);
        $frozen = $input->getOption('frozen');
        $exclude_non_member = $input->getOption('exclude_non_member');

        $allowed_from_emails = $this->mailer_service->getAllowedEmails();

        if (in_array($from_email, $allowed_from_emails)) {
            $from = [$from_email => array_search($from_email, $allowed_from_emails)];
        } else {
            // email not listed !
            $output->writeln('<fg=red;> cet expéditeur n\'est pas autorisé ! </>');

            return 2;
        }

        if (!$subject) {
            $output->writeln('<fg=red;> le sujet est requis ! </>');

            return 2;
        }

        // It decides who gets a mail that cannot be taken back: never guess it.
        if (false === $tolerance) {
            $output->writeln('<fg=red;> la tolérance doit être un nombre entier de jours ! </>');

            return 2;
        }

        $body = file_get_contents($file);

        if (!$body) {
            $output->writeln('<fg=red;> file content not found ! </>');

            return 2;
        }/*$template = $this->getContainer()->get('twig')->createTemplate($body);
            $body = $template->render(array());*/

        $qb = $this->em->getRepository(Membership::class)->createQueryBuilder('m');
        $qb = $qb->andWhere('m.withdrawn = 0'); // do not include withdrawn
        if (!$frozen) {
            $output->writeln('<fg=cyan;>>>></><fg=yellow;> ne pas inclure les comptes gelés </>');
            $qb = $qb->andWhere('m.frozen != 1');
        } else {
            $output->writeln('<fg=cyan;>>>></><fg=yellow;> les comptes gelés sont inclus </>');
        }

        $last_registration = new \DateTime();
        $last_registration->modify('-' . $this->params->get('registration_duration'));
        if ($tolerance && $tolerance > 0) {
            $last_registration->modify('-' . $tolerance . ' days');
        }

        if ($tolerance >= 0) {
            $output->writeln('<fg=cyan;>>>></><fg=green;> membres avec dernière adhésion après le </><fg=yellow;>' . $last_registration->format('d M Y') . ' </>');
            $qb = $qb->leftJoin('m.registrations', 'r')->addSelect('r'); // registrations
            $qb = $qb->leftJoin('m.registrations', 'lr', Join::WITH, 'lr.date > r.date')->addSelect('lr')
                ->andWhere('lr.id IS NULL') // registration is the last one registered
            ;
            $qb = $qb->andWhere('r.date > :lastregistrationdategt')->setParameter('lastregistrationdategt', $last_registration);
        } else {
            $output->writeln('<fg=cyan;>>>></><fg=yellow;> tous les membres </>');
        }

        $memberships = $qb->getQuery()->getResult();
        $to = [];
        foreach ($memberships as $membership) {
            foreach ($membership->getBeneficiaries() as $beneficiary) {
                $to[] = $beneficiary->getEmail();
            }
        }
        if (!$exclude_non_member) {
            $non_members = $this->em->getRepository(User::class)->findNonMembers(true);
            foreach ($non_members as $user) {
                $to[] = $user->getEmail();
            }
        }
        $message = (new Email())
            ->subject($subject)
            ->from(...$from)
            ->html($body)
        ;
        if ($test_email && filter_var($test_email, FILTER_VALIDATE_EMAIL)) {
            $output->writeln('<fg=cyan;>>>> mode test, BAT envoyé à ' . $test_email . ' </>');
            $message->to($test_email);
        } elseif ($test_email && !filter_var($test_email, FILTER_VALIDATE_EMAIL)) {
            $output->writeln('<fg=red;> Mail BAT wrong format ! </>');

            return 2;
        } else {
            $message->to(...$from);
            $message->bcc(...$to);
        }
        MailMetadata::written($message);
        $this->mailer->send($message);

        $output->writeln('<fg=cyan;>>>></><fg=green;> message envoyé à ' . count($to) . ' beneficiaires (' . count($memberships) . ' comptes membre) </>');

        return 0;
    }
}
