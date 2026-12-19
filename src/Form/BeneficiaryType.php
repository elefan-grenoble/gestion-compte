<?php

namespace App\Form;

use App\Entity\Beneficiary;
use App\Entity\Formation;
use App\Entity\User;
use App\EventListener\BeneficiaryInitializationSubscriber;
use App\Repository\CommissionRepository;
use App\Repository\FormationRepository;
use App\Security\EscalationVoter;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class BeneficiaryType extends AbstractType
{
    private $use_fly_and_fixed;
    private $fly_and_fixed_entity_flying;
    private bool $address_required_for_membership;
    private bool $display_address_field;
    private bool $phone_required_for_membership;
    private $tokenStorage;
    private AuthorizationCheckerInterface $authorizationChecker;
    private $validator;
    private $beneficiaryInitializationSubscriber;

    public function __construct(bool $use_fly_and_fixed, string $fly_and_fixed_entity_flying, bool $address_required_for_membership, bool $display_address_field, bool $phone_required_for_membership, TokenStorageInterface $tokenStorage, ValidatorInterface $validator, BeneficiaryInitializationSubscriber $beneficiaryInitializationSubscriber, AuthorizationCheckerInterface $authorizationChecker)
    {
        $this->use_fly_and_fixed = $use_fly_and_fixed;
        $this->fly_and_fixed_entity_flying = $fly_and_fixed_entity_flying;
        $this->address_required_for_membership = $address_required_for_membership;
        $this->display_address_field = $display_address_field;
        $this->phone_required_for_membership = $phone_required_for_membership;
        $this->tokenStorage = $tokenStorage;
        $this->validator = $validator;
        $this->beneficiaryInitializationSubscriber = $beneficiaryInitializationSubscriber;
        $this->authorizationChecker = $authorizationChecker;
    }

    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        // grab the user, do a quick sanity check that one exists
        $user = $this->tokenStorage->getToken()->getUser();
        if (!$user) {
            throw new \LogicException(
                'cannot be used without an authenticated user!'
            );
        }

        $builder
            ->add('user', UserType::class)
            ->add('lastname', TextType::class, ['label' => 'Nom de famille'])
            ->add('firstname', TextType::class, ['label' => 'Prénom'])
            ->add('phone', TextType::class, ['label' => 'Téléphone', 'required' => false])
        ;

        // Not displaying the field has no effect while the address is required: it must still be filled in
        if ($this->address_required_for_membership || $this->display_address_field) {
            $builder->add('address', AddressType::class, ['label' => false, 'required' => $this->address_required_for_membership]);
        }

        $canChangeStatus = $this->authorizationChecker->isGranted('member.status.edit');
        // the formations of the beneficiary that the current user cannot give: they stay as they are
        $locked = [];

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($user, $canChangeStatus, &$locked): void {
            $form = $event->getForm();
            // The phone is only mandatory when registering a new beneficiary: existing ones can still be edited without it
            $beneficiary = $event->getData();
            if ($this->phone_required_for_membership && (!$beneficiary instanceof Beneficiary || !$beneficiary->getId())) {
                $form->add('phone', TextType::class, [
                    'label' => 'Téléphone',
                    'required' => true,
                    'constraints' => [new NotBlank(['message' => 'Le téléphone du bénéficiaire est requis'])],
                ]);
            }
            if ($canChangeStatus) {
                if ($this->use_fly_and_fixed && $this->fly_and_fixed_entity_flying == 'Beneficiary') {
                    $form->add('flying', ChoiceType::class, [
                        'choices'  => [
                            'Oui' => true,
                            'Non' => false,
                        ],
                        'required' => true,
                        'label' => 'Equipe volante',
                    ]);
                } else {
                    $form->add('flying', HiddenType::class, [
                        'data' => '0',
                        'label' => false,
                    ]);
                }
            }
            if (is_object($user) && ($user->hasRole('ROLE_USER_MANAGER') || $user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_SUPER_ADMIN'))) {
                $form->add('commissions', EntityType::class, [
                    'class' => 'App:Commission',
                    'choice_label' => 'name',
                    'multiple' => true,
                    'required' => false,
                    'label' => 'Commission(s)',
                ]);
            } elseif (is_object($user) && ($user->getBeneficiary() && count($user->getBeneficiary()->getOwnedCommissions()))) {
                $form->add('commissions', EntityType::class, [
                    'class' => 'App:Commission',
                    'choices' => $user->getBeneficiary()->getOwnedCommissions(),
                    'choice_label' => 'name',
                    'multiple' => true,
                    'required' => true,
                    'label' => 'Commission(s) / College(s)',
                    'query_builder' => function (CommissionRepository $repository) {
                        $qb = $repository->createQueryBuilder('c');

                        return $qb->orderBy('c.name', 'ASC');
                    },
                ]);
            }
            if ($this->authorizationChecker->isGranted('formation.assign')) {
                $beneficiary = $event->getData();
                $locked = [];
                if ($beneficiary instanceof Beneficiary) {
                    foreach ($beneficiary->getFormations() as $formation) {
                        if (!$this->authorizationChecker->isGranted(EscalationVoter::GIVE_FORMATION, $formation)) {
                            $locked[] = $formation;
                        }
                    }
                }
                $form->add('formations', EntityType::class, [
                    'class' => 'App:Formation',
                    'choice_label' => 'name',
                    'multiple' => true,
                    'required' => false,
                    'label' => 'Formation(s)',
                    'query_builder' => function (FormationRepository $repository) {
                        $qb = $repository->createQueryBuilder('f');

                        return $qb->orderBy('f.name', 'ASC');
                    },
                    'choice_attr' => function (Formation $formation): array {
                        return $this->authorizationChecker->isGranted(EscalationVoter::GIVE_FORMATION, $formation) ? [] : ['disabled' => 'disabled'];
                    },
                ]);
            }
        });

        // a formation that the current user cannot give is neither added nor removed
        $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event) use (&$locked): void {
            $beneficiary = $event->getData();
            if (!$beneficiary instanceof Beneficiary || !$event->getForm()->has('formations')) {
                return;
            }
            foreach ($beneficiary->getFormations()->toArray() as $formation) {
                if (!in_array($formation, $locked, true) && !$this->authorizationChecker->isGranted(EscalationVoter::GIVE_FORMATION, $formation)) {
                    $beneficiary->removeFormation($formation);
                }
            }
            foreach ($locked as $formation) {
                if (!$beneficiary->getFormations()->contains($formation)) {
                    $beneficiary->addFormation($formation);
                }
            }
        });

        if ($this->display_address_field && !$this->address_required_for_membership) {
            // An address left completely blank means "no address" (a partially filled one is still rejected by validation)
            $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event): void {
                $beneficiary = $event->getData();
                if ($beneficiary instanceof Beneficiary && $beneficiary->getAddress() && $beneficiary->getAddress()->isBlank()) {
                    $beneficiary->setAddress(null);
                }
            });
        }

        $builder->addEventSubscriber($this->beneficiaryInitializationSubscriber);
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => Beneficiary::class,
        ]);
    }

    public function getBlockPrefix()
    {
        return 'App_beneficiary';
    }
}
