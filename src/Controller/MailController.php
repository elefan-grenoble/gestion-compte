<?php

namespace App\Controller;

use App\Entity\Beneficiary;
use App\Entity\EmailLog;
use App\Entity\Shift;
use App\Entity\User;
use App\Form\AutocompleteBeneficiaryCollectionType;
use App\Form\MarkdownEditorType;
use App\Mail\MailMetadata;
use App\Mail\MailQueueStatus;
use App\Service\MailerService;
use App\Service\SearchUserFormHelper;
use Michelf\Markdown;
use Psr\Log\LoggerInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Email controller.
 *
 * @Route("admin/mail")
 *
 * @Security("is_granted('ROLE_USER_MANAGER')")
 */
class MailController extends AbstractController
{
    /**
     * Edit a message.
     *
     * @Route("/to/{id}", name="mail_edit_one_beneficiary", methods={"GET","POST"})
     */
    public function editActionOneBeneficiary(Request $request, Beneficiary $beneficiary, MailerService $mailer_service)
    {
        $mailform = $this->getMailForm($mailer_service, [$beneficiary]);
        $non_members = $this->getNonMemberEmails();

        return $this->render('admin/mail/send.html.twig', [
            'form' => $mailform->createView(),
            'non_members' => $non_members,
        ]);
    }

    /**
     * @Route("/to_bucket/{id}", name="mail_bucketshift", methods={"GET","POST"})
     */
    public function mailBucketShift(Request $request, Shift $shift, MailerService $mailer_service)
    {
        if ($shift) {
            $em = $this->getDoctrine()->getManager();
            $shifts = $em->getRepository(Shift::class)->findBy(['job' => $shift->getJob(), 'start' => $shift->getStart(), 'end' => $shift->getEnd()]);
            $beneficiaries = [];
            foreach ($shifts as $shift) {
                if ($shift->getShifter()) {
                    $beneficiaries[] = $shift->getShifter();
                }
            }
            $mailform = $this->getMailForm($mailer_service, $beneficiaries);
            $non_members = $this->getNonMemberEmails();

            return $this->render('admin/mail/send.html.twig', [
                'form' => $mailform->createView(),
                'non_members' => $non_members,
            ]);
        }
    }

    /**
     * Choose the recipients with the filters of the members, then write the
     * mail to them (see editAction()).
     *
     * @Route("/", name="mail_index", methods={"GET"})
     */
    public function indexAction(SearchUserFormHelper $formHelper): Response
    {
        $form = $formHelper->createMailRecipientsFilterForm(
            $this->createFormBuilder(null, ['action' => $this->generateUrl('mail_edit')])
        );

        return $this->render('admin/mail/recipients.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Write a message: to the members found by the filters of indexAction(),
     * or to anyone (the recipients are chosen in the form).
     *
     * @Route("/ecrire", name="mail_edit", methods={"GET","POST"})
     */
    public function editAction(Request $request, SearchUserFormHelper $formHelper, MailerService $mailer_service)
    {
        $form = $formHelper->createMailRecipientsFilterForm($this->createFormBuilder());
        $form->handleRequest($request);
        $qb = $formHelper->initSearchQuery($this->getDoctrine()->getManager());

        $to = [];
        if ($form->isSubmitted() && $form->isValid()) {
            $qb = $formHelper->processSearchFormData($form, $qb);
            $members = $qb->getQuery()->getResult();
            foreach ($members as $member) {
                foreach ($member->getBeneficiaries() as $beneficiary) {
                    $to[] = $beneficiary;
                }
            }
        }
        $non_members = $this->getNonMemberEmails();

        $mailform = $this->getMailForm($mailer_service, $to);

        return $this->render('admin/mail/send.html.twig', [
            'form' => $mailform->createView(),
            'non_members' => $non_members,
        ]);
    }

    /**
     * Send a message.
     *
     * @Route("/send", name="mail_send", methods={"POST"})
     */
    public function sendAction(Request $request, MailerInterface $mailer, MailerService $mailer_service, LoggerInterface $logger, MailQueueStatus $queueStatus)
    {
        $mailform = $this->getMailForm($mailer_service);
        $mailform->handleRequest($request);
        if ($mailform->isSubmitted() && $mailform->isValid()) {
            $em = $this->getDoctrine()->getManager();
            // beneficiaries
            $beneficiaries = $mailform->get('to')->getData();
            // non-member
            $cci = $mailform->get('cci')->getData();
            $nonMembers = json_decode($cci);
            foreach ($nonMembers as $nonMember) {
                /** @var User $user */
                $user = $em->getRepository(User::class)->findOneBy(['email' => $nonMember]);
                if (is_object($user)) {
                    $fake_beneficiary = new Beneficiary();
                    $fake_beneficiary->setFlying(false);
                    $fake_beneficiary->setUser($user);
                    $fake_beneficiary->setFirstname($user->getUsername());
                    $fake_beneficiary->setLastname(' ');
                    $beneficiaries[] = $fake_beneficiary;
                }
            }
            // en non-member

            $nb = 0;
            $errored = [];
            // The mails of one sending are one line of the mail history.
            $sentBy = $this->getUser() instanceof User ? $this->getUser() : null;
            $batchId = bin2hex(random_bytes(16));
            // Waiting in the history for the crontab to send them, or sent now (see MailQueueStatus).
            $queue = $queueStatus->shouldQueue();

            $from_email = $mailform->get('from')->getData();
            if (in_array($from_email, $mailer_service->getAllowedEmails())) {
                $from_name_and_address = array_search($from_email, $mailer_service->getAllowedEmails());
                $from_name = preg_replace('/<.*>$/', '', $from_name_and_address);
                $from = new Address($from_email, $from_name);
            } else {
                // email not listed !
                $this->addFlash('error', 'cet email n\'est pas autorisé !');

                return $this->redirectToRoute('mail_index');
            }
            $content = $mailform->get('message')->getData();
            $parser = new Markdown();
            $parser->hard_wrap = true;
            $content = $parser->transform($content);
            $emailTemplate = $mailform->get('template')->getData();
            if ($emailTemplate) {
                $content = str_replace('{{template_content}}', $content, $emailTemplate->getContent());
            }

            $template = $this->get('twig')->createTemplate($content);
            // A group keeps its text once, before the personalisation (see below). A single mail keeps its own.
            $grouped = count($beneficiaries) > 1;
            $groupTextToKeep = $grouped;
            foreach ($beneficiaries as $beneficiary) {
                $body = $this->get('twig')->render($template, ['beneficiary' => $beneficiary]);

                try {
                    $message = (new Email())
                        ->subject($mailform->get('subject')->getData())
                        ->from($from)
                        ->to(new Address($beneficiary->getEmail(), $beneficiary->getFirstname() . ' ' . $beneficiary->getLastname()))
                        ->html($body)
                    ;
                    MailMetadata::written($message, $sentBy, $batchId, !$grouped);
                    if ($queue) {
                        MailMetadata::queue($message);
                    }
                    $mailer->send($message);
                    ++$nb;
                } catch (TransportExceptionInterface $exception) {
                    $errored[] = $beneficiary->getEmail();
                }

                // The first mail of the group is in the history now: it keeps the text with its Twig tags.
                if ($groupTextToKeep) {
                    $groupTextToKeep = false;

                    try {
                        $em->getRepository(EmailLog::class)->keepBatchBody($batchId, $content);
                    } catch (\Throwable $e) {
                        $logger->warning('Mail history: the text of the group could not be recorded: ' . $e->getMessage());
                    }
                }
            }
            if ($queue) {
                // Flashes are shown as HTML: the link is ours, the number is an integer.
                $this->addFlash('success', sprintf(
                    '%d message%s en file d\'envoi : l\'avancement est visible dans l\'<a href="%s" style="color: inherit; text-decoration: underline;">historique des mails</a>.',
                    $nb,
                    $nb > 1 ? 's' : '',
                    $this->generateUrl('admin_email_log_index')
                ));
                if (!empty($errored)) {
                    $this->addFlash('warning', 'Impossible d\'envoyer à : ' . implode(', ', $errored));
                }
            } elseif ($nb > 1) {
                $this->addFlash('success', $nb . ' messages envoyés');
                if (!empty($errored)) {
                    $this->addFlash('warning', 'Impossible d\'envoyer à : ' . implode(', ', $errored));
                }
            } else {
                $this->addFlash('success', 'message envoyé');
            }
        }

        return $this->redirectToRoute('mail_index');
    }

    private function getMailForm(MailerService $mailer_service, $to = [])
    {
        return $this->createFormBuilder()
            ->setAction($this->generateUrl('mail_send'))
            ->setMethod('POST')
            ->add('from', ChoiceType::class, [
                'label' => 'Depuis',
                'required' => false,
                'choices' => $mailer_service->getAllowedEmails(),
            ])
            ->add('to', AutocompleteBeneficiaryCollectionType::class, [
                'data' => $to,
                'label' => 'Destinataire(s)',
            ])
            ->add('cci', HiddenType::class, ['label' => 'Non-membres', 'required' => false])
            ->add('template', EntityType::class, [
                'class' => 'App:EmailTemplate',
                'placeholder' => '',
                'choice_label' => 'name',
                'multiple' => false,
                'required' => false,
                'label' => 'Modèle',
            ])
            ->add('subject', TextType::class, ['label' => 'Sujet', 'required' => true])
            ->add('message', MarkdownEditorType::class, ['label' => 'Message', 'required' => true, 'attr' => ['class' => 'materialize-textarea']])
            ->getForm()
        ;
    }

    private function getNonMemberEmails()
    {
        $em = $this->getDoctrine()->getManager();
        $non_members = $em->getRepository(User::class)->findNonMembers(true);
        $list = [];
        foreach ($non_members as $non_member) {
            $list[$non_member->getEmail()] = '';
        }

        return $list;
    }
}
