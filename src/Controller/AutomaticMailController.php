<?php

namespace App\Controller;

use App\Entity\AutomaticMailSetting;
use App\Form\AutomaticMailSettingType;
use App\Mail\AutomaticMail;
use App\Mail\AutomaticMailCatalog;
use App\Mail\AutomaticMailer;
use App\Mail\AutomaticMailPreview;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;

/**
 * The mails the application sends by itself: what each one is for, when it
 * leaves, and what it looks like. Open to the user managers (who see the mail
 * history) and to the process managers, who can also disable the mails and
 * rewrite their subject and body (see AutomaticMailer), as they edit Contenus.
 *
 * @Route("admin/mails/automatiques")
 */
class AutomaticMailController extends AbstractController
{
    /**
     * @Route("/", name="admin_automatic_mail_index", methods={"GET"})
     *
     * @Security("is_granted('ROLE_USER_MANAGER') or is_granted('ROLE_PROCESS_MANAGER')")
     */
    public function indexAction(AutomaticMailCatalog $catalog, AutomaticMailer $mailer, EntityManagerInterface $em): Response
    {
        $settings = [];
        foreach ($em->getRepository(AutomaticMailSetting::class)->findAll() as $setting) {
            $settings[$setting->getCode()] = $setting;
        }
        $enabled = [];
        foreach ($catalog->all() as $code => $mail) {
            $enabled[$code] = $mailer->isEnabled($mail, $settings[$code] ?? null);
        }

        return $this->render('admin/mail/automatic/index.html.twig', [
            'mails_by_category' => $catalog->byCategory(),
            'senders' => $this->senders(),
            'settings' => $settings,
            'enabled' => $enabled,
        ]);
    }

    /**
     * @Route("/{code}", name="admin_automatic_mail_show", methods={"GET"}, requirements={"code"="[a-z0-9-]+"})
     *
     * @Security("is_granted('ROLE_USER_MANAGER') or is_granted('ROLE_PROCESS_MANAGER')")
     */
    public function showAction(string $code, AutomaticMailCatalog $catalog, AutomaticMailer $mailer, AutomaticMailPreview $preview, LoggerInterface $logger): Response
    {
        $mail = $this->find($catalog, $code);
        $setting = $mailer->setting($code);

        $subject = $mail->getSubject();
        $body = null;
        $error = null;

        try {
            $subject = $preview->subject($mail, $setting ? $setting->getSubject() : null);
            $body = $preview->render($mail, $setting ? $setting->getBody() : null);
        } catch (\Throwable $e) {
            // A Twig error in an editable text, for instance: the page still describes the mail.
            $logger->warning('Automatic mail preview "' . $code . '": ' . $e->getMessage());
            $error = $e->getMessage();
        }

        return $this->render('admin/mail/automatic/show.html.twig', [
            'mail' => $mail,
            'setting' => $setting,
            'enabled' => $mailer->isEnabled($mail, $setting),
            'senders' => $this->senders(),
            'subject' => $subject,
            'body' => $body,
            'error' => $error,
            'reset_form' => $setting ? $this->resetForm($code)->createView() : null,
        ]);
    }

    /**
     * @Route("/{code}/modifier", name="admin_automatic_mail_edit", methods={"GET","POST"}, requirements={"code"="[a-z0-9-]+"})
     *
     * @Security("is_granted('ROLE_PROCESS_MANAGER')")
     */
    public function editAction(Request $request, string $code, AutomaticMailCatalog $catalog, AutomaticMailer $mailer, AutomaticMailPreview $preview, EntityManagerInterface $em): Response
    {
        $mail = $this->find($catalog, $code);
        $setting = $mailer->setting($code);
        $defaultBody = $preview->defaultBodySource($mail);

        $form = $this->createForm(AutomaticMailSettingType::class, [
            'enabled' => $mailer->isEnabled($mail, $setting),
            'subject' => $setting ? $setting->getSubject() : null,
            // The body to start from: the one of the admin, or the one of the code.
            'body' => $setting && null !== $setting->getBody() ? $setting->getBody() : $defaultBody,
        ], [
            'mandatory' => $mail->isMandatory(),
            'default_subject' => $mail->getSubject(),
        ]);
        $form->handleRequest($request);

        $previewSubject = null;
        $previewBody = null;
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $subject = $this->blankToNull($data['subject']);
            // The body of the code, unchanged: nothing is stored, the mail follows the code.
            $body = $this->sameText($data['body'], $defaultBody) ? null : $this->blankToNull($data['body']);

            try {
                $previewSubject = $preview->subject($mail, $subject);
                $previewBody = $preview->render($mail, $body);
            } catch (\Throwable $e) {
                $form->addError(new FormError('Le mail ne s\'affiche pas : ' . $e->getMessage()));
            }

            $save = $form->get('save');
            $enabled = $mail->isMandatory() || (bool) $data['enabled'];
            if ($save instanceof ClickableInterface && $save->isClicked() && $enabled) {
                if (null === $subject && '' === trim($mail->getSubject())) {
                    $form->get('subject')->addError(new FormError('Un mail sans sujet ne peut pas être envoyé : écris son sujet, ou décoche « Envoyer ce mail ».'));
                }
                if ($this->isBlank($data['body'])) {
                    $form->get('body')->addError(new FormError('Un mail sans contenu ne peut pas être envoyé : écris son contenu, ou décoche « Envoyer ce mail ».'));
                }
            }
            if ($form->isValid() && $save instanceof ClickableInterface && $save->isClicked()) {
                if ($enabled === $mail->isEnabledByDefault() && null === $subject && null === $body) {
                    // Back to the mail of the code.
                    if ($setting) {
                        $em->remove($setting);
                    }
                } else {
                    $setting ??= new AutomaticMailSetting($code);
                    $setting->setEnabled($enabled)->setSubject($subject)->setBody($body)->touch($this->getUser());
                    $em->persist($setting);
                }
                $em->flush();
                $this->addFlash('success', 'Le mail « ' . $mail->getLabel() . ' » est enregistré.');

                return $this->redirectToRoute('admin_automatic_mail_show', ['code' => $code]);
            }
        }

        return $this->render('admin/mail/automatic/edit.html.twig', [
            'mail' => $mail,
            'form' => $form->createView(),
            'preview_subject' => $previewSubject,
            'preview_body' => $previewBody,
        ]);
    }

    /**
     * The switch of the list and of the page of a mail: sends the mail or not,
     * without touching its subject and its body.
     *
     * @Route("/{code}/envoi", name="admin_automatic_mail_toggle", methods={"POST"}, requirements={"code"="[a-z0-9-]+"})
     *
     * @Security("is_granted('ROLE_PROCESS_MANAGER')")
     */
    public function toggleAction(Request $request, string $code, AutomaticMailCatalog $catalog, AutomaticMailer $mailer, AutomaticMailPreview $preview, EntityManagerInterface $em): Response
    {
        $mail = $this->find($catalog, $code);
        $back = 'index' === $request->request->get('back')
            ? $this->redirectToRoute('admin_automatic_mail_index')
            : $this->redirectToRoute('admin_automatic_mail_show', ['code' => $code]);

        if (!$this->isCsrfTokenValid('automatic_mail_toggle', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré, recommence.');

            return $back;
        }
        if ($mail->isMandatory()) {
            $this->addFlash('error', 'Le mail « ' . $mail->getLabel() . ' » est toujours envoyé : il ne peut pas être désactivé.');

            return $back;
        }

        $enabled = (bool) $request->request->get('enabled');
        $setting = $mailer->setting($code);
        $noSubject = '' === trim($setting && null !== $setting->getSubject() ? $setting->getSubject() : $mail->getSubject());
        if ($enabled && ($noSubject || $this->isBlank($setting && null !== $setting->getBody() ? $setting->getBody() : $preview->defaultBodySource($mail)))) {
            $this->addFlash('error', 'Le mail « ' . $mail->getLabel() . ' » n\'a pas encore de sujet ou de contenu : écris-le (bouton Modifier) avant de l\'activer.');

            return $back;
        }
        if ($enabled === $mail->isEnabledByDefault() && (null === $setting || !$setting->isContentChanged())) {
            // As in the code (enabled or not, subject and body): nothing to store.
            if ($setting) {
                $em->remove($setting);
            }
        } else {
            $setting ??= new AutomaticMailSetting($code);
            $setting->setEnabled($enabled)->touch($this->getUser());
            $em->persist($setting);
        }
        $em->flush();
        $this->addFlash('success', 'Le mail « ' . $mail->getLabel() . ' » ' . ($enabled ? 'est envoyé.' : 'ne part plus.'));

        return $back;
    }

    /**
     * Back to the mail of the code: enabled or not as in the code, with its subject and its body.
     *
     * @Route("/{code}/retablir", name="admin_automatic_mail_reset", methods={"POST"}, requirements={"code"="[a-z0-9-]+"})
     *
     * @Security("is_granted('ROLE_PROCESS_MANAGER')")
     */
    public function resetAction(Request $request, string $code, AutomaticMailCatalog $catalog, AutomaticMailer $mailer, EntityManagerInterface $em): Response
    {
        $mail = $this->find($catalog, $code);
        $form = $this->resetForm($code);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $setting = $mailer->setting($code);
            if ($setting) {
                $em->remove($setting);
                $em->flush();
            }
            $this->addFlash('success', 'Le mail « ' . $mail->getLabel() . ' » est revenu à sa version d\'origine.');
        }

        return $this->redirectToRoute('admin_automatic_mail_show', ['code' => $code]);
    }

    /**
     * @return FormInterface<null>
     */
    private function resetForm(string $code): FormInterface
    {
        return $this->createFormBuilder()
            ->setAction($this->generateUrl('admin_automatic_mail_reset', ['code' => $code]))
            ->setMethod('POST')
            ->getForm()
        ;
    }

    /**
     * A body with no text (nor image): an empty mail.
     */
    private function isBlank(?string $body): bool
    {
        return null === $body || '' === trim(strip_tags($body, '<img>'));
    }

    private function blankToNull(?string $text): ?string
    {
        return null === $text || '' === trim($text) ? null : $text;
    }

    /**
     * Same text, whatever the line endings and the spaces at the end (a
     * textarea sends \r\n).
     */
    private function sameText(?string $a, string $b): bool
    {
        $normalize = function (string $text): string {
            return trim((string) preg_replace('/[ \t]+$/m', '', str_replace("\r\n", "\n", $text)));
        };

        return null !== $a && $normalize($a) === $normalize($b);
    }

    private function find(AutomaticMailCatalog $catalog, string $code): AutomaticMail
    {
        $mail = $catalog->find($code);
        if (null === $mail) {
            throw new NotFoundHttpException('Unknown automatic mail.');
        }

        return $mail;
    }

    /**
     * The address each kind of sender stands for, as configured in the .env.
     *
     * @return array<string, string>
     */
    private function senders(): array
    {
        $member = $this->getParameter('emails.member');
        $shift = $this->getParameter('emails.shift');

        return [
            AutomaticMail::SENDER_MEMBER => $member['from_name'] . ' <' . $member['address'] . '>',
            AutomaticMail::SENDER_SHIFT => $shift['from_name'] . ' <' . $shift['address'] . '>',
            AutomaticMail::SENDER_TRANSACTIONAL => (string) $this->getParameter('transactional_mailer_user'),
        ];
    }
}
