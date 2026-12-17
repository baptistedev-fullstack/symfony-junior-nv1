<?php

namespace App\Tests\Controller;

use App\Entity\Member;
use App\Security\Role;
use App\Tests\MemberTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class SessionTest extends WebTestCase
{
    use MemberTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->clearLoginAttempts();
    }

    public function testVisitorIsSentToLogin(): void
    {
        $this->client->request('GET', '/profil');

        $this->assertResponseRedirects('/connexion');
    }

    public function testMemberDisabledWhileLoggedInIsSentBackToLogin(): void
    {
        $this->createMember('lea@example.com');
        $this->logIn($this->client);
        $this->assertProfileIsShown();

        $this->change(static fn (Member $member) => $member->disable());

        $this->assertProfileIsRefused();
    }

    public function testRememberMeSurvivesTheSession(): void
    {
        $this->createMember('lea@example.com');
        $this->logIn($this->client, rememberMe: true);

        $cookie = $this->client->getCookieJar()->get('REMEMBERME');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertEqualsWithDelta(time() + 7 * 24 * 3600, (int) $cookie->getExpiresTime(), 60);
        $this->closeBrowser();

        $this->assertProfileIsShown();
    }

    public function testNobodyIsRememberedWithoutAsking(): void
    {
        $this->createMember('lea@example.com');
        $this->logIn($this->client);

        $this->assertNull($this->client->getCookieJar()->get('REMEMBERME'));
        $this->closeBrowser();

        $this->assertProfileIsRefused();
    }

    public function testRememberMeIsRefusedForADisabledMember(): void
    {
        $this->createMember('lea@example.com');
        $this->logIn($this->client, rememberMe: true);
        $this->closeBrowser();

        $this->change(static fn (Member $member) => $member->disable());

        $this->assertProfileIsRefused();
    }

    public function testLogoutForgetsTheMember(): void
    {
        $this->createMember('lea@example.com');
        $this->logIn($this->client, rememberMe: true);
        $this->client->followRedirect();

        $this->client->submitForm('Se déconnecter');

        // Le bouton Précédent ne doit pas rouvrir les pages privées gardées par le navigateur.
        $this->assertResponseHeaderSame('Clear-Site-Data', '"cache"');
        $this->assertNull($this->client->getCookieJar()->get('REMEMBERME'));
        $this->assertProfileIsRefused();
    }

    public function testRemovingARoleClosesTheSession(): void
    {
        $this->createMember('lea@example.com', Role::Admin);
        $this->logIn($this->client);
        $this->assertProfileIsShown();

        $this->change(static fn (Member $member) => $member->changeRole(Role::Member));

        $this->assertProfileIsRefused();
    }

    /**
     * @param \Closure(Member): void $change
     */
    private function change(\Closure $change): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $member = $entityManager->getRepository(Member::class)->findOneBy(['email' => 'lea@example.com']);
        $this->assertNotNull($member);
        $change($member);
        $entityManager->flush();
    }

    /**
     * Fermer le navigateur efface le cookie de session, pas celui de « se souvenir de moi ».
     */
    private function closeBrowser(): void
    {
        $this->assertNotNull($this->client->getCookieJar()->get('MOCKSESSID'));
        $this->client->getCookieJar()->expire('MOCKSESSID');
    }

    private function assertProfileIsShown(): void
    {
        $this->client->request('GET', '/profil');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'lea@example.com');
    }

    private function assertProfileIsRefused(): void
    {
        $this->client->request('GET', '/profil');
        $this->assertResponseRedirects('/connexion');
    }
}
