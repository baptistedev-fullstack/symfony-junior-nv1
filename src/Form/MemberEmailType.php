<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Le champ d'une adresse de connexion, le même à l'inscription et au changement.
 *
 * @extends AbstractType<string>
 */
class MemberEmailType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'Adresse email',
            // « username » : le gestionnaire de mots de passe retient cette adresse comme identifiant.
            'attr' => ['maxlength' => 180, 'autocomplete' => 'username'],
            // Le formulaire retirerait aussi les espaces invisibles : Member::normalizeEmail() décide seul.
            'trim' => false,
            'invalid_message' => 'Cette adresse email n\'est pas valide.',
        ]);
    }

    public function getParent(): string
    {
        return EmailType::class;
    }
}
