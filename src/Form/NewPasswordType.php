<?php

namespace App\Form;

use App\Account\PasswordData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<PasswordData>
 */
class NewPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('password', ChosenPasswordType::class, [
                'first_options' => ['label' => 'Nouveau mot de passe', 'help' => ChosenPasswordType::HELP],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PasswordData::class,
            'csrf_message' => 'Le formulaire a expiré, réessayez.',
            'extra_fields_message' => 'Le formulaire est invalide.',
            'invalid_message' => 'Le formulaire est invalide.',
            'post_max_size_message' => 'Le formulaire envoyé est trop volumineux.',
        ]);
    }
}
