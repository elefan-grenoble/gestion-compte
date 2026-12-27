<?php

namespace App\Controller;

use App\Entity\DynamicContent;
use App\Twig\EditableText;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;

/**
 * Dynamic content controller.
 *
 * @Route("content")
 */
class DynamicContentController extends AbstractController
{
    /**
     * Lists all dynamic contents.
     *
     * @Route("/", name="dynamic_content_list", methods={"GET"})
     *
     * @Security("is_granted('ROLE_PROCESS_MANAGER')")
     */
    public function listAction(Request $request, EditableText $editableText)
    {
        $em = $this->getDoctrine()->getManager();
        $dynamicContents = $em->getRepository(DynamicContent::class)->findAll();
        $dynamicContentsByType = [];
        $refusals = [];

        foreach ($dynamicContents as $dynamicContent) {
            $type = $dynamicContent->getType();
            if (!isset($dynamicContentsByType[$type])) {
                $dynamicContentsByType[$type] = [];
            }
            $dynamicContentsByType[$type][] = $dynamicContent;
            $refusals[$dynamicContent->getId()] = $this->refusal($dynamicContent, $editableText);
        }

        return $this->render('admin/content/list.html.twig', [
            'dynamicContentsByType' => $dynamicContentsByType,
            'refusals' => $refusals,
        ]);
    }

    /**
     * Edit a dynamic content.
     *
     * @Route("/{id}/edit", name="dynamic_content_edit", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_PROCESS_MANAGER')")
     */
    public function dynamicContentEditAction(Request $request, DynamicContent $dynamicContent, EditableText $editableText)
    {
        $em = $this->getDoctrine()->getManager();
        $current_user = $this->get('security.token_storage')->getToken()->getUser();

        $form = $this->createForm('App\Form\DynamicContentType', $dynamicContent);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $refusal = $this->refusal($dynamicContent, $editableText)) {
            $form->get('content')->addError(new FormError($refusal));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            if ($dynamicContent->getContent() == null) {
                $dynamicContent->setContent('');
            }
            $dynamicContent->setUpdatedBy($current_user);
            $em->persist($dynamicContent);
            $em->flush();

            $this->addFlash('success', 'Contenu dynamique édité !');

            return $this->redirectToRoute('dynamic_content_list');
        }

        return $this->render('admin/content/edit.html.twig', [
            'dynamicContent' => $dynamicContent,
            'form' => $form->createView(),
        ]);
    }

    private function refusal(DynamicContent $dynamicContent, EditableText $editableText): ?string
    {
        return $dynamicContent->isWrittenInTwig() ? $editableText->refusalOf($dynamicContent->getContent()) : null;
    }
}
