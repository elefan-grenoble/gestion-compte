<?php

namespace App\Command;

use App\Entity\Beneficiary;
use App\Mail\AutomaticMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * Sends the automatic mail "no longer new" to the beneficiaries who stopped
 * being new (see Beneficiary::isNew()) in the last days, once each.
 *
 * The status is computed, never stored: it is lost when the seniority is
 * reached or when a shift is done. Only the last days are looked at, so that
 * the members who stopped being new long ago (before this mail was enabled,
 * for instance) do not get it.
 */
class NoLongerNewCommand extends Command
{
    public const MAIL = 'beneficiary-no-longer-new';

    /** @var EntityManagerInterface */
    private $em;

    /** @var ContainerBagInterface */
    private $params;

    /** @var AutomaticMailer */
    private $automaticMailer;

    /** @var RouterInterface */
    private $router;

    public function __construct(EntityManagerInterface $em, ContainerBagInterface $params, AutomaticMailer $automaticMailer, RouterInterface $router)
    {
        $this->em = $em;
        $this->params = $params;
        $this->automaticMailer = $automaticMailer;
        $this->router = $router;

        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('app:user:no_longer_new')
            ->setDescription('Send the mail "no longer new" to the beneficiaries who stopped being new')
            ->setHelp('Run it every day. The mail is disabled by default: write it and enable it in Administration > Mails automatiques.')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Only the beneficiaries who stopped being new in the last days', 7)
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = (int) $input->getOption('days');
        if ($days < 1) {
            $output->writeln('<error>--days must be at least 1</error>');

            return 2;
        }

        if (!$this->automaticMailer->isSent(self::MAIL)) {
            $output->writeln('The mail "no longer new" is disabled (Administration > Mails automatiques): nothing to do.');

            return 0;
        }

        $minMonths = (int) $this->params->get('beneficiary_new_min_months');
        $minShifts = (int) $this->params->get('beneficiary_new_min_shifts');
        $onlyCarriedOut = (bool) $this->params->get('use_card_reader_to_validate_shifts');
        if ($minMonths <= 0 && $minShifts <= 0) {
            $output->writeln('Nobody is ever new (BENEFICIARY_NEW_MIN_MONTHS and BENEFICIARY_NEW_MIN_SHIFTS are 0): nothing to do.');

            return 0;
        }

        $now = new \DateTime();
        $since = (clone $now)->modify('-' . $days . ' days');
        $from = $this->params->get('emails.member');
        $homeUrl = $this->router->generate('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);

        $count = 0;
        foreach ($this->em->getRepository(Beneficiary::class)->findMaybeNoLongerNewSince($since, $now, $minMonths, $onlyCarriedOut) as $beneficiary) {
            $noLongerNewAt = $beneficiary->getNoLongerNewAt($minMonths, $minShifts, $onlyCarriedOut, $now);
            if (null === $noLongerNewAt || $noLongerNewAt < $since) {
                continue;
            }

            $email = (new Email())
                // No subject in the code: the one written in the admin.
                ->subject('')
                ->from(new Address($from['address'], $from['from_name']))
                ->to($beneficiary->getEmail())
            ;
            if (!$this->automaticMailer->send(self::MAIL, $email, ['beneficiary' => $beneficiary, 'home_url' => $homeUrl])) {
                // Empty subject or body: AutomaticMailer logged it, the next run will try again.
                $output->writeln('<error>The mail "no longer new" was not sent: is its subject or its body empty?</error>');

                return 1;
            }

            $beneficiary->setNoLongerNewMailSentAt(new \DateTime());
            $this->em->flush();
            $output->writeln('Mail sent to #' . $beneficiary->getMemberNumber() . ' ' . $beneficiary->getDisplayName());
            ++$count;
        }

        $output->writeln($count . ' mail(s) sent');

        return 0;
    }
}
