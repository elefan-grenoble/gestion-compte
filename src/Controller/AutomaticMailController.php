<?php

namespace App\Controller;

use App\Mail\AutomaticMail;
use App\Mail\AutomaticMailCatalog;
use App\Mail\AutomaticMailPreview;
use Psr\Log\LoggerInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;

/**
 * The mails the application sends by itself: what each one is for, when it
 * leaves, and what it looks like (read only).
 *
 * @Route("admin/mails/automatiques")
 */
class AutomaticMailController extends AbstractController
{
    /**
     * @Route("/", name="admin_automatic_mail_index", methods={"GET"})
     *
     * @Security("is_granted('ROLE_USER_MANAGER')")
     */
    public function indexAction(AutomaticMailCatalog $catalog): Response
    {
        return $this->render('admin/mail/automatic/index.html.twig', [
            'mails_by_category' => $catalog->byCategory(),
            'senders' => $this->senders(),
        ]);
    }

    /**
     * @Route("/{code}", name="admin_automatic_mail_show", methods={"GET"}, requirements={"code"="[a-z0-9-]+"})
     *
     * @Security("is_granted('ROLE_USER_MANAGER')")
     */
    public function showAction(string $code, AutomaticMailCatalog $catalog, AutomaticMailPreview $preview, LoggerInterface $logger): Response
    {
        $mail = $this->find($catalog, $code);

        try {
            $body = $preview->render($mail);
            $error = null;
        } catch (\Throwable $e) {
            // An editable text with a Twig error, for instance: the page still describes the mail.
            $logger->warning('Automatic mail preview "' . $code . '": ' . $e->getMessage());
            $body = null;
            $error = $e->getMessage();
        }

        return $this->render('admin/mail/automatic/show.html.twig', [
            'mail' => $mail,
            'senders' => $this->senders(),
            'body' => $body,
            'error' => $error,
        ]);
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
