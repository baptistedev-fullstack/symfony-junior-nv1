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
     * Envoie un formulaire que la page ne propose pas, avec un jeton et une origine justes : seul le droit peut manquer.
     *
     * @param array<string, mixed> $fields
     */
    private function forgePost(KernelBrowser $client, string $url, array $fields = []): void
    {
        $client->request('POST', $url, $fields + ['_csrf_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
    }

    /**
     * Passe par le bouton de la fiche du membre, avec un client déjà connecté en administrateur ou en responsable.
     */
    private function impersonate(KernelBrowser $client, Member $member): void
    {
        $client->request('GET', '/admin/membres/'.$member->getId());
        $client->submitForm('Voir le site en tant que '.$member->getName());
        $client->followRedirect();
        $this->assertSelectorTextContains('.impersonation', 'Vous voyez le site en tant que '.$member->getName().'.');
    }

    private function findMember(string $email): Member
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        // Relit la base, et non les objets gardés en mémoire par la requête précédente.
        $entityManager->clear();
        $member = $entityManager->getRepository(Member::class)->findOneBy(['email' => $email]);
        $this->assertNotNull($member);

        return $member;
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
