<?php

namespace App\Controller;

use App\Entity\OpeningHour;
use App\Form\OpeningHourType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\HttpFoundation\Request;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use App\Entity\OpeningHourKind;
use Symfony\Component\Form\FormInterface;

/**
 * Admin OpeningHour controller.
 *
 * @Route("admin/openinghours")
 */
class AdminOpeningHourController extends AbstractController
{
    /**
     * List all opening hours.
     *
     * @Route("/", name="admin_openinghour_index", methods={"GET"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function indexAction(Request $request)
    {
        $em = $this->getDoctrine()->getManager();

        $openingHours = $em->getRepository(OpeningHour::class)->findAll();
        $openingHourKinds = $em->getRepository(OpeningHourKind::class)->findAll();

        return $this->render('admin/openinghour/index.html.twig', [
            'openingHours' => $openingHours,
            'openingHourKinds' => $openingHourKinds,
        ]);
    }

    /**
     * Add new opening hour.
     *
     * @Route("/new", name="admin_openinghour_new", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function newAction(Request $request)
    {
        $em = $this->getDoctrine()->getManager();

        $openingHour = new OpeningHour();

        $form = $this->createForm(OpeningHourType::class, $openingHour);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $closed = $form->get('closed')->getData();
            $start = $form->get('start')->getData();
            $end = $form->get('end')->getData();
            $openingHour->setStart($closed ? null : new \DateTime($start));
            $openingHour->setEnd($closed ? null : new \DateTime($end));

            $em->persist($openingHour);
            $em->flush();

            $this->addFlash('success', "L'horaire a bien été crée !");

            return $this->redirectToRoute('admin_openinghour_index');
        }

        return $this->render('admin/openinghour/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * Edit opening hour.
     *
     * @Route("/edit/{id}", name="admin_openinghour_edit", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function editAction(Request $request, OpeningHour $openingHour)
    {
        $em = $this->getDoctrine()->getManager();

        $form = $this->createForm(OpeningHourType::class, $openingHour);
        $form->handleRequest($request);

        $closed = $form->get('closed')->getData();

        if ($request->isMethod('GET')) {
            $form->get('start')->setData($closed ? null : $openingHour->getStart()->format('H:i'));
            $form->get('end')->setData($closed ? null : $openingHour->getEnd()->format('H:i'));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $start = $form->get('start')->getData();
            $end = $form->get('end')->getData();
            $openingHour->setStart($closed ? null : new \DateTime($start));
            $openingHour->setEnd($closed ? null : new \DateTime($end));

            $em->persist($openingHour);
            $em->flush();

            $this->addFlash('success', "L'horaire a bien été éditée !");

            return $this->redirectToRoute('admin_openinghour_index');
        }

        return $this->render('admin/openinghour/edit.html.twig', [
            'form' => $form->createView(),
            'delete_form' => $this->getDeleteForm($openingHour)->createView(),
        ]);
    }

    /**
     * Delete opening hour.
     *
     * @Route("/{id}", name="admin_openinghour_delete", methods={"DELETE"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function deleteAction(Request $request, OpeningHour $openingHour)
    {

        $form = $this->getDeleteForm($openingHour);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em = $this->getDoctrine()->getManager();
            $em->remove($openingHour);
            $em->flush();

            $this->addFlash('success', "L'horaire a bien été supprimée !");

            return $this->redirectToRoute('admin_openinghour_index');
        }

        return $this->redirectToRoute('admin_openinghour_index');
    }

    /**
     * Opening hours widget generator.
     *
     * @Route("/widget_generator", name="admin_openinghour_widget_generator", methods={"GET","POST"})
     *
     * @Security("is_granted('ROLE_ADMIN')")
     */
    public function widgetGeneratorAction(Request $request)
    {
        $form = $this->createFormBuilder()
            ->add('kind', EntityType::class, [
                'label' => "Quel type d'horaire d'ouverture ?",
                'class' => 'App:OpeningHourKind',
                'choice_label' => 'name',
                'multiple' => false,
            ])
            ->add('title', CheckboxType::class, [
                'required' => false,
                'data' => true,
                'label' => 'Afficher le titre du widget ?',
                'attr' => ['class' => 'filled-in'],
            ])
            ->add('kind_title', CheckboxType::class, [
                'required' => false,
                'data' => true,
                'label' => 'Afficher les détails du type d\'horaire d\'ouverture ?',
                'attr' => ['class' => 'filled-in'],
            ])
            ->add('align', ChoiceType::class, [
                'label' => 'Alignement',
                'choices'  => ['centré' => 'center', 'gauche' => 'left'],
                'data' => 'center',
            ])
            ->add('generate', SubmitType::class, ['label' => 'Générer'])
            ->getForm()
        ;

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            $widgetQueryString = 'opening_hour_kind_id=' . ($data['kind'] ? $data['kind']->getId() : '') . '&title=' . ($data['title'] ? 1 : 0) . '&kind_title=' . ($data['kind_title'] ? 1 : 0) . '&align=' . $data['align'];

            return $this->render('admin/openinghour/widget_generator.html.twig', [
                'form' => $form->createView(),
                'query_string' => $widgetQueryString,
            ]);
        }

        return $this->render('admin/openinghour/widget_generator.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    /**
     * @return FormInterface
     */
    protected function getDeleteForm(OpeningHour $openingHour)
    {
        return $this->createFormBuilder()
            ->setAction($this->generateUrl('admin_openinghour_delete', ['id' => $openingHour->getId()]))
            ->setMethod('DELETE')
            ->getForm()
        ;
    }
}
