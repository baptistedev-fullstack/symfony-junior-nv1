<?php

namespace App\Account;

use App\Validator\MemberName;

/**
 * La saisie du formulaire de profil.
 */
class ProfileData
{
    #[MemberName]
    public ?string $name = null {
        set(?string $value) => null === $value ? null : mb_trim($value);
    }
}
