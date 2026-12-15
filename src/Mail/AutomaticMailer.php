<?php

namespace App\Mail;

use App\Entity\AutomaticMailSetting;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;
use Twig\TemplateWrapper;

/**
 * Sends the automatic mails (see AutomaticMailCatalog) with the settings of
 * the admin: a disabled mail is not sent, and the subject and the body can be
 * rewritten (Twig, with the same variables as the template of the code).
 *
 * A rewritten subject or body that does not render (a variable removed since,
 * a Twig error...) never blocks a mail: the one of the code is sent instead,
 * and the error is logged.
 */
class AutomaticMailer
{
    /** @var MailerInterface */
    private $mailer;

    /** @var Environment */
    private $twig;

    /** @var AutomaticMailCatalog */
    private $catalog;

    /** @var EntityManagerInterface */
    private $em;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(MailerInterface $mailer, Environment $twig, AutomaticMailCatalog $catalog, EntityManagerInterface $em, LoggerInterface $logger)
    {
        $this->mailer = $mailer;
        $this->twig = $twig;
        $this->catalog = $catalog;
        $this->em = $em;
        $this->logger = $logger;
    }

    /**
     * Sends the mail, unless the admin disabled it.
     *
     * @param Email                       $email       the mail with its subject (the one of the code), sender and recipients; the body is set here
     * @param array<string, mixed>        $context     the variables of the template
     * @param null|string|TemplateWrapper $defaultBody the body when the admin did not rewrite it; default: the template of the catalog
     *
     * @return bool false when the mail is disabled, or its subject or its body empty
     */
    public function send(string $code, Email $email, array $context, $defaultBody = null): bool
    {
        $mail = $this->mail($code);
        $setting = $this->setting($code);

        if (!$this->isEnabled($mail, $setting)) {
            $this->logger->info(sprintf('Automatic mail "%s" not sent: disabled in the admin.', $code));

            return false;
        }

        $html = $this->renderBody($mail, $setting ? $setting->getBody() : null, $context, $defaultBody);
        if ('' === trim(strip_tags($html, '<img>'))) {
            // A mail empty by default, enabled before being written: nothing to send.
            $this->logger->warning(sprintf('Automatic mail "%s" not sent: its body is empty.', $code));

            return false;
        }

        $subject = $this->renderSubject($mail, $setting ? $setting->getSubject() : null, (string) $email->getSubject(), $context);
        if ('' === trim($subject)) {
            // A mail with no subject by default, enabled before being written.
            $this->logger->warning(sprintf('Automatic mail "%s" not sent: its subject is empty.', $code));

            return false;
        }

        $email->html($html);
        $email->subject($subject);

        $this->mailer->send($email);

        return true;
    }

    public function setting(string $code): ?AutomaticMailSetting
    {
        return $this->em->getRepository(AutomaticMailSetting::class)->findOneBy(['code' => $code]);
    }

    public function isEnabled(AutomaticMail $mail, ?AutomaticMailSetting $setting): bool
    {
        if ($mail->isMandatory()) {
            return true;
        }

        return null === $setting ? $mail->isEnabledByDefault() : $setting->isEnabled();
    }

    /**
     * The mail leaves, with the settings of the admin: lets the code skip the
     * work of a mail that is disabled.
     */
    public function isSent(string $code): bool
    {
        return $this->isEnabled($this->mail($code), $this->setting($code));
    }

    /**
     * The body: the one of the admin, or the default one if it does not render.
     *
     * @param array<string, mixed>        $context
     * @param null|string|TemplateWrapper $defaultBody
     */
    public function renderBody(AutomaticMail $mail, ?string $body, array $context, $defaultBody = null): string
    {
        if (null !== $body) {
            try {
                return $this->renderString($body, $context);
            } catch (\Throwable $e) {
                $this->logger->error(sprintf('Automatic mail "%s": the body written in the admin does not render, the default one is sent. %s', $mail->getCode(), $e->getMessage()));
            }
        }

        return $this->twig->render($defaultBody ?? $mail->getTemplate(), $context);
    }

    /**
     * The subject: the one of the admin, or the default one if it does not render.
     *
     * @param array<string, mixed> $context
     */
    public function renderSubject(AutomaticMail $mail, ?string $subject, string $default, array $context): string
    {
        if (null !== $subject) {
            try {
                return $this->renderSubjectTemplate($subject, $context);
            } catch (\Throwable $e) {
                $this->logger->error(sprintf('Automatic mail "%s": the subject written in the admin does not render, the default one is sent. %s', $mail->getCode(), $e->getMessage()));
            }
        }

        return $default;
    }

    /**
     * Renders a subject written in the admin; throws if it does not render.
     *
     * @param array<string, mixed> $context
     */
    public function renderSubjectTemplate(string $subject, array $context): string
    {
        // A subject is plain text: no HTML escaping of the variables, and on one line.
        return trim((string) preg_replace('/\s+/', ' ', $this->renderString('{% autoescape false %}' . $subject . '{% endautoescape %}', $context)));
    }

    /**
     * Renders a Twig template written in the admin; throws if it does not render.
     *
     * @param array<string, mixed> $context
     */
    public function renderString(string $template, array $context): string
    {
        return $this->twig->createTemplate($template)->render($context);
    }

    private function mail(string $code): AutomaticMail
    {
        $mail = $this->catalog->find($code);
        if (null === $mail) {
            throw new \LogicException(sprintf('The automatic mail "%s" is not in AutomaticMailCatalog.', $code));
        }

        return $mail;
    }
}
