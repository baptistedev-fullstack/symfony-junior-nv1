<?php

namespace App\Form\Extension;

use App\Form\PlainTextTransformer;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Tous les champs texte (TextType et ses types enfants, comme EmailType) refusent les saisies altérées,
 * sauf les mots de passe : jamais affichés ni enregistrés en clair, ils gardent tous leurs caractères.
 * Seul l'UTF-8 invalide y est refusé, par les contraintes de RegistrationData.
 *
 * TextareaType hérite aussi de TextType : une zone de texte refuserait ici les retours à la ligne.
 */
final class PlainTextExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [TextType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // On remonte les parents : un type maison basé sur PasswordType est exclu aussi.
        for ($type = $builder->getType(); null !== $type; $type = $type->getParent()) {
            if ($type->getInnerType() instanceof PasswordType) {
                return;
            }
        }

        $builder->addViewTransformer(new PlainTextTransformer());
    }
}
