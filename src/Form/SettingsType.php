<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * @extends AbstractType<array<string, mixed>>
 */
class SettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('display_gauge', CheckboxType::class, ['label' => 'Afficher la jauge', 'required' => false, 'attr' => ['class' => 'filled-in']])
            ->add('main_color', ColorType::class, [
                'label' => 'Couleur principale',
                'required' => false,
                'attr' => ['class' => 'filled-in'],
                // ColorType does not check the value on the server: it ends up in the CSS of every page
                'constraints' => [new Regex(['pattern' => '/^#[0-9a-fA-F]{6}$/', 'message' => 'La couleur doit être au format #RRGGBB.'])],
            ])
        ;
    }
}
