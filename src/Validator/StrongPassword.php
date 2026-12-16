<?php

namespace App\Validator;

use App\Form\PlainTextTransformer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Les règles d'un mot de passe choisi, les mêmes à l'inscription et au changement.
 *
 * Elles portent sur le mot de passe en clair, aux octets exacts de la saisie : ni nettoyé ni normalisé.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class StrongPassword extends Assert\Compound
{
    /**
     * @param array<string, mixed> $options
     */
    protected function getConstraints(array $options): array
    {
        return [
            // Un seul message, le premier qui échoue.
            new Assert\Sequentially([
                new Assert\NotBlank(message: 'Choisissez un mot de passe.'),
                new Assert\Length(min: 12, minMessage: 'Le mot de passe doit contenir au moins 12 caractères.', charsetMessage: PlainTextTransformer::MESSAGE),
                // En octets, comme la limite du hachage : au-delà, celui-ci lève une exception.
                new Assert\Length(max: 4096, maxMessage: 'Le mot de passe est trop long.', countUnit: Assert\Length::COUNT_BYTES),
                new Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'Ce mot de passe est trop facile à deviner.'),
            ]),
        ];
    }
}
