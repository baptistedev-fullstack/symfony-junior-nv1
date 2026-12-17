<?php

namespace App\Account;

use App\Validator\MemberName;
use App\Validator\StrongPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * La saisie du formulaire d'inscription : un Member à moitié rempli n'existe donc jamais.
 * L'adresse email et ses règles viennent d'EmailData.
 */
#[Assert\GroupSequence(['RegistrationData', 'Database'])]
class RegistrationData extends EmailData
{
    #[MemberName]
    public ?string $name = null {
        set(?string $value) => null === $value ? null : mb_trim($value);
    }

    #[StrongPassword]
    public ?string $password = null;
}
