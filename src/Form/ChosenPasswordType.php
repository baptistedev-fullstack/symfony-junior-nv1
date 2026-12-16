<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Un mot de passe choisi, saisi deux fois, le même champ à l'inscription et au changement.
 *
 * @extends AbstractType<string>
 */
class ChosenPasswordType extends AbstractType
{
    public const HELP = 'Au moins 12 caractères. Les espaces, les accents et les emojis sont acceptés.';

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'type' => PasswordType::class,
            'invalid_message' => 'Les deux mots de passe ne sont pas identiques.',
            'options' => [
                'attr' => ['autocomplete' => 'new-password'],
                'invalid_message' => PlainTextTransformer::MESSAGE,
            ],
            'first_options' => [
                'label' => 'Mot de passe',
                'help' => self::HELP,
            ],
            'second_options' => ['label' => 'Confirmez le mot de passe'],
        ]);
    }

    public function getParent(): string
    {
        return RepeatedType::class;
    }
}
