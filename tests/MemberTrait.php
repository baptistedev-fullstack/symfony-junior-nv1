<?php

namespace App\Tests;

use App\Entity\Member;
use App\Security\Role;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée des membres enregistrés en base ; à utiliser dans un KernelTestCase démarré.
 */
trait MemberTrait
{
    private function createMember(string $email = 'lea@example.com', Role $role = Role::Member, string $password = 'un mot de passe solide', bool $enabled = true): Member
    {
        $member = new Member($email, ucfirst(strstr($email, '@', true)), new DatePoint('2026-01-10 10:00 UTC'), $role);
        $member->changePassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($member, $password));
        if (!$enabled) {
            $member->disable();
        }

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($member);
        $entityManager->flush();

        return $member;
    }
}
