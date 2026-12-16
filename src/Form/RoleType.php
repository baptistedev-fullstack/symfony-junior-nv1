<?php

namespace App\Form;

use App\Security\Role;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * @extends AbstractType<array{role: ?Role}>
 */
class RoleType extends AbstractType
{
    private const MESSAGE = 'Choisissez un rôle de la liste.';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('role', EnumType::class, [
                'class' => Role::class,
                'label' => 'Rôle',
                'choice_label' => static fn (Role $role): string => $role->label(),
                'invalid_message' => self::MESSAGE,
                'constraints' => [new NotNull(message: self::MESSAGE)],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_message' => 'Le formulaire a expiré, réessayez.',
            'extra_fields_message' => 'Le formulaire est invalide.',
            'invalid_message' => 'Le formulaire est invalide.',
            'post_max_size_message' => 'Le formulaire envoyé est trop volumineux.',
        ]);
    }
}
