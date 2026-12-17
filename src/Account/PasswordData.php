<?php

namespace App\Account;

use App\Validator\StrongPassword;

/**
 * La saisie d'un nouveau mot de passe.
 */
class PasswordData
{
    #[StrongPassword]
    public ?string $password = null;
}
