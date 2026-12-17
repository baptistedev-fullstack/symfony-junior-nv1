<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Les règles du nom, les mêmes à l'inscription et sur le profil.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class MemberName extends Assert\Compound
{
    /**
     * @param array<string, mixed> $options
     */
    protected function getConstraints(array $options): array
    {
        $message = 'Le nom doit contenir entre 2 et 50 caractères.';

        return [
            // Un seul message, le premier qui échoue.
            new Assert\Sequentially([
                new Assert\NotBlank(message: 'Indiquez votre nom.'),
                new Assert\Length(min: 2, max: 50, minMessage: $message, maxMessage: $message),
            ]),
        ];
    }
}
