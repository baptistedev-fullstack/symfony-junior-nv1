<?php

namespace App\Security;

use App\Entity\Member;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuse les comptes désactivés.
 */
final class AccountChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        // Rien ici : avant la vérification du mot de passe, le message révélerait à n'importe qui que le compte existe.
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof Member && !$user->isEnabled()) {
            throw new CustomUserMessageAccountStatusException('Ce compte est désactivé. Contactez un responsable.');
        }
    }
}
