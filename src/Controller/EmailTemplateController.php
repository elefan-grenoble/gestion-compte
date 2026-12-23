<?php

namespace App\Controller;

use App\Entity\EmailTemplate;
use App\Form\EmailTemplateType;
use App\Twig\EditableText;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;

/**
 * Email template controller.
 *
 * @Route("emailTemplate")
 */
class EmailTemplateController extends AbstractController
{
    /**
     * Lists all email templates.
     *
     * @Route("/", name="email_template_list", methods={"GET"})
     *
     * @Security("is_granted('ROLE_PROCESS_MANAGER')")
     */
    public function listAction(Request $request, EditableText $editableText)
    {
        $em = $this->getDoctrine()->getManager();
        $emailTemplates = $em->getRepository(EmailTemplate::class)->findAll();

        $refusals = [];
        foreach ($emailTemplates as $emailTemplate) {
            $refusals[$emailTemplate->getId()] = $editableText->refusalOf($emailTemplate->wrap(''));
        }

        return $this->render('admin/mail/template/list.html.twig', [
            'emailTemplates' => $emailTemplates,
            'refusals' => $refusals,
        ]);
    }

    /**
     * Create an email template.
     *
     * @Route("/new", name="email_template_new", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_PROCESS_MANAGER')")
     */
    public function newAction(Request $request, EditableText $editableText)
    {
        $em = $this->getDoctrine()->getManager();
        $current_user = $this->get('security.token_storage')->getToken()->getUser();

        $emailTemplate = new EmailTemplate();
        $form = $this->createForm(EmailTemplateType::class, $emailTemplate);
        $form->handleRequest($request);
        $this->checkText($form, $emailTemplate, $editableText);

        if ($form->isSubmitted() && $form->isValid()) {
            $emailTemplate->setCreatedBy($current_user);
            $em->persist($emailTemplate);
            $em->flush();

            $this->addFlash('success', "Modèle d'email créé");

            return $this->redirectToRoute('email_template_list');
        }

        return $this->render('admin/mail/template/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Edit an email template.
     *
     * @Route("/{id}/edit", name="email_template_edit", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_PROCESS_MANAGER')")
     */
    public function editAction(Request $request, EmailTemplate $emailTemplate, EditableText $editableText)
    {
        $em = $this->getDoctrine()->getManager();
        $current_user = $this->get('security.token_storage')->getToken()->getUser();

        $this->denyAccessUnlessGranted('edit', $emailTemplate);

        $form = $this->createForm(EmailTemplateType::class, $emailTemplate);
        $form->handleRequest($request);
        $this->checkText($form, $emailTemplate, $editableText);

        if ($form->isSubmitted() && $form->isValid()) {
            $emailTemplate->setUpdatedBy($current_user);
            $em->persist($emailTemplate);
            $em->flush();

            $this->addFlash('success', "Modèle d'email édité");

            return $this->redirectToRoute('email_template_list');
        }

        return $this->render('admin/mail/template/edit.html.twig', [
            'form' => $form->createView(),
            'emailTemplate' => $emailTemplate,
        ]);
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function checkText(FormInterface $form, EmailTemplate $emailTemplate, EditableText $editableText): void
    {
        if ($form->isSubmitted() && $refusal = $editableText->refusalOf($emailTemplate->wrap(''))) {
            $form->get('content')->addError(new FormError($refusal));
        }
    }
}
