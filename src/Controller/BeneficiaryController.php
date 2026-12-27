<?php

namespace App\Controller;

use App\Entity\Beneficiary;
use App\Entity\Membership;
use App\Form\BeneficiaryType;
use App\Service\BeneficiaryRemovalChecker;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Form;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Beneficiary controller.
 *
 * @Route("beneficiary")
 */
class BeneficiaryController extends AbstractController
{
    /** How many members the public search by first name shows at most. */
    public const MAX_FOUND_MEMBERS = 20;

    private const FIRSTNAME_TOO_SHORT = 'Indique au moins 2 lettres du prénom.';

    private $_current_app_user;

    /**
     * Returns a user current representation.
     */
    public function getCurrentAppUser(): UserInterface
    {
        if (!$this->_current_app_user) {
            $this->_current_app_user = $this->get('security.token_storage')->getToken()->getUser();
        }

        return $this->_current_app_user;
    }

    /**
     * Displays a form to edit an existing user entity.
     *
     * @Route("/{id}/edit", name="beneficiary_edit", methods={"GET", "POST"})
     *
     * @return RedirectResponse|Response
     */
    public function editBeneficiaryAction(Request $request, Beneficiary $beneficiary)
    {
        $member = $beneficiary->getMembership();
        $this->denyAccessUnlessGranted('edit', $member);

        $editForm = $this->createForm(BeneficiaryType::class, $beneficiary);
        $editForm->handleRequest($request);

        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $em = $this->getDoctrine()->getManager();
            $em->flush();

            $this->addFlash('success', 'Mise à jour effectuée');

            return $this->redirectToShow($member);
        }

        return $this->render('beneficiary/edit_beneficiary.html.twig', [
            'beneficiary' => $beneficiary,
            'edit_form' => $editForm->createView(),
        ]);
    }

    /**
     * Set as main beneficiary.
     *
     * @Route("/{id}/set_main", name="beneficiary_set_main", methods={"GET"})
     */
    public function setAsMainBeneficiaryAction(Beneficiary $beneficiary): RedirectResponse
    {
        $member = $beneficiary->getMembership();

        $this->denyAccessUnlessGranted('edit', $member);

        $member->setMainBeneficiary($beneficiary);
        $em = $this->getDoctrine()->getManager();
        $em->persist($member);
        $em->flush();

        $this->addFlash('success', 'Le changement de bénéficiaire principal a été effectué');

        return $this->redirectToShow($member);
    }

    /**
     * Detaches a beneficiary entity.
     *
     * @Route("/{id}/detach", name="beneficiary_detach", methods={"POST"})
     */
    public function detachBeneficiaryAction(Request $request, Beneficiary $beneficiary): RedirectResponse
    {
        $member = $beneficiary->getMembership();

        $this->denyAccessUnlessGranted('edit', $member);

        if ($beneficiary->isMain()) {
            $this->addFlash('error', 'Un bénéficiaire principal ne peut pas être détaché');

            return $this->redirectToShow($member);
        }

        $form = $this->createFormBuilder()
            ->setAction($this->generateUrl('beneficiary_detach', ['id' => $beneficiary->getId()]))
            ->setMethod('POST')
            ->getForm()
        ;
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em = $this->getDoctrine()->getManager();

            // first we remove the beneficiary from the current member
            $member->removeBeneficiary($beneficiary);
            $em->persist($member);

            // check if there is a existing membership with this main beneficiary (artefact ?)
            $existing_member = $em->getRepository(Membership::class)->findOneBy(['mainBeneficiary' => $beneficiary]);
            if ($existing_member) {
                $new_member = $existing_member;
                $new_member->setMainBeneficiary($beneficiary);
            } else {
                // then we create a new membership
                $new_member = new Membership();
                // init member id
                $m = $em->getRepository(Membership::class)->findBy([], ['member_number' => 'DESC'], 1)[0];
                $mm = 1;
                if ($m instanceof Membership) {
                    $mm = $m->getMemberNumber() + 1;
                }
                $new_member->setMemberNumber($mm);
                // set main beneficiary
                $new_member->setMainBeneficiary($beneficiary);
            }
            // init other fields
            $new_member->setFlying(false);
            $new_member->setWithdrawn(false);
            $new_member->setFrozen(false);
            $new_member->setFrozenChange(false);

            $em->persist($new_member);

            $em->flush();

            $this->addFlash('success', 'Le bénéficiaire a été détaché ! Il a maintenant son propre compte.');

            return $this->redirectToShow($new_member);
        }

        return $this->redirectToShow($member);
    }

    /**
     * Deletes a beneficiary entity.
     *
     * @Route("/{id}", name="beneficiary_delete", methods={"DELETE"})
     */
    public function deleteBeneficiaryAction(Request $request, Beneficiary $beneficiary, BeneficiaryRemovalChecker $removalChecker): RedirectResponse
    {
        $member = $beneficiary->getMembership();

        $this->denyAccessUnlessGranted('edit', $member);

        $form = $this->createFormBuilder()
            ->setAction($this->generateUrl('beneficiary_delete', ['id' => $beneficiary->getId()]))
            ->setMethod('DELETE')
            ->getForm()
        ;
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $reasons = $removalChecker->reasonsNotToRemove($beneficiary);
            if ([] !== $reasons) {
                foreach ($reasons as $reason) {
                    $this->addFlash('error', $reason);
                }

                return $this->redirectToShow($member);
            }

            $em = $this->getDoctrine()->getManager();
            $em->remove($beneficiary);
            $em->flush();
        }

        return $this->redirectToShow($member);
    }

    // TODO: check if this function is ever used ?!
    private function getErrorMessages(Form $form): array
    {
        $errors = [];

        foreach ($form->getErrors() as $key => $error) {
            if ($form->isRoot()) {
                $errors['#'][] = $error->getMessage();
            } else {
                $errors[] = $error->getMessage();
            }
        }

        foreach ($form->all() as $child) {
            if (!$child->isValid()) {
                $key = (isset($child->getConfig()->getOptions()['label'])) ? $child->getConfig()->getOptions()['label'] : $child->getName();
                $errors[$key] = $this->getErrorMessages($child);
            }
        }

        return $errors;
    }

    /**
     * @Route("/find_member_number", name="find_member_number")
     */
    public function findMemberNumberAction(Request $request): Response
    {
        $em = $this->getDoctrine()->getManager();
        $loggedIn = $this->isGranted('IS_AUTHENTICATED_REMEMBERED');

        $form = $this->createFormBuilder()
            ->add('firstname', TextType::class, [
                'label' => $loggedIn ? 'Le prénom' : 'Mon prénom',
                'attr' => ['placeholder' => 'babar'],
                'constraints' => [
                    new NotBlank(['message' => self::FIRSTNAME_TOO_SHORT]),
                    new Regex(['pattern' => '/\pL.*\pL/us', 'message' => self::FIRSTNAME_TOO_SHORT]),
                ],
            ])
            // The results already show this letter: it only tells namesakes apart.
            ->add('lastname_initial', TextType::class, [
                'label' => $loggedIn ? "L'initiale du nom (facultatif)" : "L'initiale de mon nom (facultatif)",
                'required' => false,
                'attr' => ['maxlength' => 1],
                'constraints' => [new Regex(['pattern' => '/^\pL$/u', 'message' => 'Indique une seule lettre.'])],
            ])
            ->add('find', SubmitType::class, ['label' => $loggedIn ? 'Trouver le numéro' : 'Trouver mon numéro'])
            ->getForm()
        ;

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // One more than shown, to know whether some are left out.
            $beneficiaries = $em->getRepository(Beneficiary::class)->findActiveFromFirstname(
                $form->get('firstname')->getData(),
                $form->get('lastname_initial')->getData(),
                self::MAX_FOUND_MEMBERS + 1
            );

            return $this->render('beneficiary/find_member_number.html.twig', [
                'form' => null,
                'beneficiaries' => array_slice($beneficiaries, 0, self::MAX_FOUND_MEMBERS),
                'truncated' => count($beneficiaries) > self::MAX_FOUND_MEMBERS,
                'return_path' => 'confirm',
                'routeParam' => 'id',
                'params' => [],
            ]);
        }

        return $this->render('beneficiary/find_member_number.html.twig', [
            'form' => $form->createView(),
            'beneficiaries' => '',
        ]);
    }

    /**
     * @Route("/{id}/confirm", name="confirm", methods={"POST"})
     */
    public function confirmAction(Beneficiary $beneficiary, Request $request): Response
    {
        return $this->render('beneficiary/confirm.html.twig', ['beneficiary' => $beneficiary]);
    }

    private function redirectToShow(Membership $member): RedirectResponse
    {
        $user = $member->getMainBeneficiary()->getUser(); // FIXME
        if ($this->get('security.authorization_checker')->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('member_show', ['member_number' => $member->getMemberNumber()]);
        }

        return $this->redirectToRoute('member_show', ['member_number' => $member->getMemberNumber(), 'token' => $user->getTmpToken($this->get('request_stack')->getCurrentRequest()->getSession()->get('token_key') . $this->getCurrentAppUser()->getUsername())]);
    }
}
