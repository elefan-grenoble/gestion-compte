<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Settings of an automatic mail in the admin: enabled, subject and body (Twig).
 * The data is an array: enabled (bool), subject and body (strings, empty: the
 * ones of the code).
 *
 * @extends AbstractType<array<string, mixed>>
 */
class AutomaticMailSettingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('enabled', CheckboxType::class, [
                'label' => 'Envoyer ce mail',
                'required' => false,
                // A mandatory mail always leaves: the box stays checked.
                'disabled' => $options['mandatory'],
            ])
            ->add('subject', TextType::class, [
                'label' => 'Sujet',
                'required' => false,
                'attr' => ['placeholder' => $options['default_subject']],
            ])
            ->add('body', TextareaType::class, [
                'label' => 'Contenu (HTML et Twig)',
                'required' => false,
                'attr' => ['rows' => 20, 'style' => 'font-family: monospace; font-size: 13px; height: auto;'],
            ])
            ->add('preview', SubmitType::class, [
                'label' => 'Aperçu',
                'attr' => ['class' => 'btn white teal-text'],
            ])
            ->add('save', SubmitType::class, [
                'label' => 'Enregistrer',
                'attr' => ['class' => 'btn'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'mandatory' => false,
            'default_subject' => '',
        ]);
        $resolver->setAllowedTypes('mandatory', 'bool');
        $resolver->setAllowedTypes('default_subject', 'string');
    }
}
