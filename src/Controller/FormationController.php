<?php

namespace App\Controller;

use App\Entity\Formation;
use App\Form\FormationType;
use App\Security\Permission\PermissionCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\Request;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Component\Form\FormInterface;

/**
 * Formation controller.
 *
 * @Route("admin/formations")
 */
class FormationController extends AbstractController
{
    /**
     * Formations list.
     *
     * @Route("/", name="formation_list", methods={"GET"})
     *
     * @Security("is_granted('formation.view')")
     */
    public function indexAction(Request $request)
    {
        $em = $this->getDoctrine()->getManager();

        $formations = $em->getRepository(Formation::class)->findAll();

        return $this->render('admin/formation/list.html.twig', [
            'formations' => $formations,
            'permissions' => PermissionCatalog::all(),
        ]);
    }

    /**
     * Formation new.
     *
     * @Route("/new", name="formation_new", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function newAction(Request $request)
    {
        $em = $this->getDoctrine()->getManager();
        $current_user = $this->get('security.token_storage')->getToken()->getUser();

        $formation = new Formation();

        $form = $this->createForm(FormationType::class, $formation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formation->setCreatedBy($current_user);

            $em->persist($formation);
            $em->flush();

            $this->addFlash('success', 'La nouvelle formation a bien été créée !');

            return $this->redirectToRoute('formation_list');
        }

        return $this->render('admin/formation/new.html.twig', [
            'formation' => $formation,
            'form' => $form->createView(),
        ]);
    }

    /**
     * Formation edit.
     *
     * @Route("/{id}/edit", name="formation_edit", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function editAction(Request $request, Formation $formation)
    {

        $form = $this->createForm(FormationType::class, $formation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em = $this->getDoctrine()->getManager();
            $em->persist($formation);
            $em->flush();

            $this->addFlash('success', 'La formation a bien été éditée !');

            return $this->redirectToRoute('formation_list');
        }

        return $this->render('admin/formation/edit.html.twig', [
            'formation' => $formation,
            'form' => $form->createView(),
            'delete_form' => $this->getDeleteForm($formation)->createView(),
        ]);
    }

    /**
     * Formation delete.
     *
     * @Route("/{id}", name="formation_delete", methods={"DELETE"})
     *
     * @Security("is_granted('ROLE_SUPER_ADMIN')")
     */
    public function deleteAction(Request $request, Formation $formation)
    {

        $form = $this->getDeleteForm($formation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em = $this->getDoctrine()->getManager();
            $em->remove($formation);
            $em->flush();

            $this->addFlash('success', 'La formation a bien été supprimée !');
        }

        return $this->redirectToRoute('formation_list');
    }

    /**
     * @return FormInterface
     */
    protected function getDeleteForm(Formation $formation)
    {
        return $this->createFormBuilder()
            ->setAction($this->generateUrl('formation_delete', ['id' => $formation->getId()]))
            ->setMethod('DELETE')
            ->getForm()
        ;
    }
}
