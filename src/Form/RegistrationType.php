<?php

namespace App\Form;

use App\Account\RegistrationData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<RegistrationData>
 */
class RegistrationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom',
                'attr' => ['maxlength' => 50, 'autocomplete' => 'name'],
                'invalid_message' => PlainTextTransformer::MESSAGE,
            ])
            // « username » : le gestionnaire de mots de passe retient cette adresse comme identifiant.
            ->add('email', EmailType::class, [
                'label' => 'Adresse email',
                'attr' => ['maxlength' => 180, 'autocomplete' => 'username'],
                // Le formulaire retirerait aussi les espaces invisibles : Member::normalizeEmail() décide seul.
                'trim' => false,
                'invalid_message' => 'Cette adresse email n\'est pas valide.',
            ])
            ->add('password', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'Les deux mots de passe ne sont pas identiques.',
                'options' => [
                    'attr' => ['autocomplete' => 'new-password'],
                    'invalid_message' => PlainTextTransformer::MESSAGE,
                ],
                'first_options' => [
                    'label' => 'Mot de passe',
                    'help' => 'Au moins 12 caractères. Les espaces, les accents et les emojis sont acceptés.',
                ],
                'second_options' => ['label' => 'Confirmez le mot de passe'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RegistrationData::class,
            'csrf_message' => 'Le formulaire a expiré, réessayez.',
            'extra_fields_message' => 'Le formulaire est invalide.',
            'invalid_message' => 'Le formulaire est invalide.',
            'post_max_size_message' => 'Le formulaire envoyé est trop volumineux.',
        ]);
    }
}
