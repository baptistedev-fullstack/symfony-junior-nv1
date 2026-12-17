<?php

namespace App\Security;

/**
 * Les rôles d'un membre ; la valeur est le rôle Symfony, dont la hiérarchie est dans security.yaml.
 */
enum Role: string
{
    case Member = 'ROLE_USER';
    case Admin = 'ROLE_ADMIN';
    case Owner = 'ROLE_SUPER_ADMIN';

    public function label(): string
    {
        return match ($this) {
            self::Member => 'Membre',
            self::Admin => 'Administrateur',
            self::Owner => 'Responsable',
        };
    }
}
