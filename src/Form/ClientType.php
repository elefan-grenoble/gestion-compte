<?php

namespace App\Form;

use OAuth2\OAuth2;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

class ClientType extends AbstractType
{
    /** @var string[] */
    private $supportedScopes;

    /**
     * @param string $supportedScopes the scopes of the OAuth2 server, separated by spaces
     */
    public function __construct(string $supportedScopes)
    {
        $this->supportedScopes = preg_split('/\s+/', trim($supportedScopes), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder->add('urls', TextType::class, ['label' => 'return url(s)', 'attr' => [
            'placeholder' => 'https://www.example.com/a,https://www.example.com/b',
        ]])
            ->add('grant_types', ChoiceType::class, ['choices'  => [
                OAuth2::GRANT_TYPE_AUTH_CODE => OAuth2::GRANT_TYPE_AUTH_CODE,
                OAuth2::GRANT_TYPE_IMPLICIT => OAuth2::GRANT_TYPE_IMPLICIT,
                OAuth2::GRANT_TYPE_USER_CREDENTIALS => OAuth2::GRANT_TYPE_USER_CREDENTIALS,
                //                'lelefan user' => 'http://membres.lelefan.local/grants/user',
                OAuth2::GRANT_TYPE_CLIENT_CREDENTIALS => OAuth2::GRANT_TYPE_CLIENT_CREDENTIALS,
                OAuth2::GRANT_TYPE_REFRESH_TOKEN => OAuth2::GRANT_TYPE_REFRESH_TOKEN,
                OAuth2::GRANT_TYPE_EXTENSIONS => OAuth2::GRANT_TYPE_EXTENSIONS], 'multiple' => true])
            ->add('scopes', ChoiceType::class, [
                'label' => 'Portées autorisées',
                'help' => 'Ce que les jetons de ce client peuvent ouvrir. oauth_login : connecter un membre. api_... : lire ou écrire par l\'API, à réserver au client créé pour l\'outil concerné.',
                'choices' => array_combine($this->supportedScopes, $this->supportedScopes),
                'multiple' => true,
                'required' => false,
            ])
            ->add('service', EntityType::class, [
                'class' => 'App:Service',
                'choice_label'     => 'name',
                'multiple'     => false,
                'required' => true,
                'label' => 'Service',
            ])
        ;
    }
}
