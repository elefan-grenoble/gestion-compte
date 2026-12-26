<?php

namespace App\Form;

use App\Entity\Membership;
use App\Entity\Registration;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class MemberType extends AbstractType
{
    private $tokenStorage;
    private AuthorizationCheckerInterface $authorizationChecker;

    public function __construct(TokenStorageInterface $tokenStorage, AuthorizationCheckerInterface $authorizationChecker)
    {
        $this->tokenStorage = $tokenStorage;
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

        $canChangeStatus = $this->authorizationChecker->isGranted('member.status.edit');

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($user, $canChangeStatus): void {
            $form = $event->getForm();
            $memberData = $event->getData();

            if (is_object($user) && ($user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_SUPER_ADMIN'))) {
                $form->add('member_number', IntegerType::class, ['label' => 'Numéro d\'adhérent']);
            } else {
                $form->add('member_number', IntegerType::class, ['label' => 'Numéro d\'adhérent', 'disabled' => true]);
            }

            if (is_object($user)) {
                if ($canChangeStatus) {
                    if ($memberData && $memberData->getId()) { // in not new
                        $form->add('withdrawn', CheckboxType::class, [
                            'label' => 'Compte fermé',
                            'required' => false,
                            'attr' => ['class' => 'filled-in']]);
                        $form->add('frozen', CheckboxType::class, [
                            'label' => 'Compte gelé',
                            'required' => false,
                            'attr' => ['class' => 'filled-in']]);
                    }
                }
            }

            $form->add('mainBeneficiary', BeneficiaryType::class, ['label' => ' ']);

            if ($memberData && !$memberData->getId()) {
                $form->add('lastRegistration', RegistrationType::class, ['label' => ' ', 'data_class' => Registration::class]);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => Membership::class,
        ]);
    }

    public function getBlockPrefix()
    {
        return 'App_membership';
    }
}
