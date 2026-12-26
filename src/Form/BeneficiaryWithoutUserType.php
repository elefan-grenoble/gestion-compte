<?php

namespace App\Form;

use App\EventListener\BeneficiaryInitializationSubscriber;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class BeneficiaryWithoutUserType extends BeneficiaryType
{
    private $use_fly_and_fixed;
    private $fly_and_fixed_entity_flying;

    public function __construct(bool $use_fly_and_fixed, string $fly_and_fixed_entity_flying, bool $address_required_for_membership, bool $display_address_field, bool $phone_required_for_membership, TokenStorageInterface $tokenStorage, ValidatorInterface $validator, BeneficiaryInitializationSubscriber $beneficiaryInitializationSubscriber, AuthorizationCheckerInterface $authorizationChecker)
    {
        parent::__construct($use_fly_and_fixed, $fly_and_fixed_entity_flying, $address_required_for_membership, $display_address_field, $phone_required_for_membership, $tokenStorage, $validator, $beneficiaryInitializationSubscriber, $authorizationChecker);
    }

    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        parent::buildForm($builder, $options);
        $builder->remove('user');
    }
}
