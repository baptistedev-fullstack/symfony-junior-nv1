<?php

namespace App\Form;

use App\Account\EmailData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<EmailData>
 */
class EmailChangeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', MemberEmailType::class)
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EmailData::class,
            'csrf_message' => 'Le formulaire a expiré, réessayez.',
            'extra_fields_message' => 'Le formulaire est invalide.',
            'invalid_message' => 'Le formulaire est invalide.',
            'post_max_size_message' => 'Le formulaire envoyé est trop volumineux.',
        ]);
    }
}
