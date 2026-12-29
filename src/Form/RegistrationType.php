<?php

namespace App\Form;

use App\Entity\Registration;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\GreaterThan;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class RegistrationType extends AbstractType
{
    private $local_currency_name;
    private $tokenStorage;

    public function __construct(string $local_currency_name, TokenStorageInterface $tokenStorage)
    {
        $this->local_currency_name = $local_currency_name;
        $this->tokenStorage = $tokenStorage;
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

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($user): void {
            // ... adding the name field if needed
            $form = $event->getForm();
            $registration = $event->getData();

            $form->add('date', DateType::class, [
                'label' => 'Date',
                'disabled' => !is_object($user) || (!($user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_SUPER_ADMIN'))),
                'html5' => false,
                'widget' => 'single_text',
                'attr' => [
                    'class' => 'datepicker',
                ],
            ]);

            if (!is_object($user) || !$user->hasRole('ROLE_SUPER_ADMIN')) {
                if ($registration) {
                    if (!$registration->getAmount()) {
                        $form->add('amount', TextType::class, ['label' => 'Montant', 'attr' => ['placeholder' => '15'],
                            'constraints' => [self::moreThanZero()]]);
                    } else {
                        $form->add('amount', TextType::class, ['label' => 'Montant', 'attr' => ['disabled' => 'true']]);
                    }
                    $form->add('registrar', EntityType::class, [
                        'label' => 'Enregistrée par',
                        'class' => 'App:User',
                        'query_builder' => function (EntityRepository $er) {
                            return $er->createQueryBuilder('u')
                                ->leftJoin('u.beneficiary', 'b')
                                ->addSelect('b')
                                ->orderBy('u.username', 'ASC')
                            ;
                        },
                        'choice_label' => 'username',
                        'attr' => [
                            'disabled' => !is_null($registration->getRegistrar()),
                        ],
                    ]);
                    $form->add('mode', ChoiceType::class, [
                        'choices' => [
                            'Espèce' => Registration::TYPE_CASH,
                            'Chèque' => Registration::TYPE_CHECK,
                            $this->local_currency_name => Registration::TYPE_LOCAL,
                            'HelloAsso' => Registration::TYPE_HELLOASSO,
                        ],
                        'label' => 'Mode de réglement',
                        'attr' => [
                            'disabled' => !is_null($registration->getMode()),
                        ],
                    ]); // todo, make it dynamic
                }
            } else {
                $form->add('amount', TextType::class, ['label' => 'Montant', 'attr' => ['placeholder' => '15'],
                    'constraints' => [new NotBlank()]]);
                $form->add('registrar', EntityType::class, [
                    'label' => 'Enregistrée par',
                    'class' => 'App:User',
                    'query_builder' => function (EntityRepository $er) {
                        return $er->createQueryBuilder('u')
                            ->leftJoin('u.beneficiary', 'b')
                            ->addSelect('b')
                            ->orderBy('u.username', 'ASC')
                        ;
                    },
                    'choice_label' => 'username',
                ]);
                $form->add('mode', ChoiceType::class, ['choices'  => [
                    'Espèce' => Registration::TYPE_CASH,
                    'Chèque' => Registration::TYPE_CHECK,
                    $this->local_currency_name => Registration::TYPE_LOCAL,
                    // 'CB' => Registration::TYPE_CREDIT_CARD,
                ], 'label' => 'Mode de réglement']); // todo, make it dynamic
            }

        });

    }

    /**
     * The amount is a text: it is read as a number first, as newRegistration()
     * does. Compared as it is, "gratuit" or "0,00" is more than 0 on PHP 8.
     */
    private static function moreThanZero(): Callback
    {
        return new Callback(static function (?string $amount, ExecutionContextInterface $context): void {
            $context->getValidator()->inContext($context)->validate((float) $amount, new GreaterThan(0));
        });
    }
}
