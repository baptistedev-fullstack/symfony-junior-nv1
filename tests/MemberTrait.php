<?php

namespace App\Tests;

use App\Entity\Member;
use App\Security\Role;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée des membres enregistrés en base et les connecte ; à utiliser dans un KernelTestCase démarré.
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

    /**
     * Passe par le vrai formulaire : loginUser() sauterait le mot de passe, le blocage des tentatives et le compte désactivé.
     */
    private function logIn(KernelBrowser $client, string $email = 'lea@example.com', string $password = 'un mot de passe solide', bool $rememberMe = false): void
    {
        $form = $client->request('GET', '/connexion')->selectButton('Se connecter')->form([
            '_username' => $email,
            '_password' => $password,
        ]);
        if ($rememberMe) {
            $form['_remember_me']->tick();
        }
        $client->submit($form);
    }

    /**
     * Un second navigateur qui a volé le cookie de session du premier, sans celui de « se souvenir de moi ».
     */
    private function copySession(KernelBrowser $client): KernelBrowser
    {
        $cookie = $client->getCookieJar()->get('MOCKSESSID');
        $this->assertNotNull($cookie);
        $copy = new KernelBrowser($client->getKernel());
        $copy->getCookieJar()->set($cookie);
        $copy->request('GET', '/profil');
        $this->assertSame(200, $copy->getResponse()->getStatusCode(), 'La copie doit marcher avant l\'action testée.');

        return $copy;
    }

    /**
     * Les tentatives ratées sont gardées dans un cache sur disque, que le retour en arrière de la base n'efface pas.
     */
    private function clearLoginAttempts(): void
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
    }
}
