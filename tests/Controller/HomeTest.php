<?php

namespace App\Tests\Controller;

use App\Tests\MemberTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class HomeTest extends WebTestCase
{
    use MemberTrait;

    public function testVisitorCanRegisterOrLogIn(): void
    {
        static::createClient()->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('main a[href="/inscription"]');
        $this->assertSelectorExists('main a[href="/connexion"]');
        $this->assertSelectorNotExists('a[href="/profil"]');
        $this->assertSelectorNotExists('form[action="/deconnexion"]');
    }

    public function testMemberSeesTheirProfileAndLogout(): void
    {
        $client = static::createClient();
        $this->clearLoginAttempts();
        $this->createMember('lea@example.com');
        $this->logIn($client);

        $client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('main a[href="/profil"]');
        $this->assertSelectorExists('form[action="/deconnexion"][method="post"]');
        $this->assertSelectorNotExists('a[href="/inscription"]');
        $this->assertSelectorNotExists('a[href="/connexion"]');
    }
}
