<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Member;
use App\Security\Role;
use App\Tests\MemberTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class ImpersonationTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use MemberTrait;

    private KernelBrowser $client;
    private Member $lea;

    protected function setUp(): void
    {
        static::mockTime();
        $this->client = static::createClient();
        $this->clearLoginAttempts();
        $this->lea = $this->createMember('lea@example.com');
        $this->createMember('admin@example.com', Role::Admin);
        $this->createMember('responsable@example.com', Role::Owner);
    }

    public function testAdminSeesTheSiteAsTheMemberThenComesBack(): void
    {
        $this->logIn($this->client, 'admin@example.com');
        $this->client->followRedirect();
        $this->assertSelectorNotExists('.impersonation');
        $this->impersonate($this->client, $this->lea);

        foreach (['/', '/profil', '/profil/modifier', '/connexion'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful();
            $this->assertSelectorTextContains('.impersonation p', 'Vous voyez le site en tant que Lea.');
            $this->assertSelectorTextSame('header .member-name', 'Lea');
        }
        $this->assertLoggedInAs('lea@example.com');

        $this->client->submitForm('Revenir à mon compte');
        $this->assertResponseRedirects('/admin/membres/'.$this->lea->getId());
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Lea');
        $this->assertSelectorNotExists('.impersonation');
        $this->assertLoggedInAs('admin@example.com');
    }

    #[DataProvider('sensitiveForms')]
    public function testSensitivePagesAreForbiddenWhileImpersonating(string $url): void
    {
        $this->logIn($this->client, 'responsable@example.com');
        $this->impersonate($this->client, $this->lea);
        $hash = $this->findMember('lea@example.com')->getPassword();
        $this->showErrorPages();

        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, $url, 'GET' === $method ? [] : [
                'email_change' => ['email' => 'pirate@example.com', '_token' => 'csrf-token'],
                'new_password' => ['password' => ['first' => 'une autre phrase 2026', 'second' => 'une autre phrase 2026'], '_token' => 'csrf-token'],
            ], server: ['HTTP_ORIGIN' => 'http://localhost']);
            $this->assertResponseStatusCodeSame(403);
            $this->assertSelectorTextSame('h1', 'Action impossible pendant un emprunt d\'identité.');
        }
        $this->assertSame($hash, $this->findMember('lea@example.com')->getPassword());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sensitiveForms(): iterable
    {
        yield 'adresse email' => ['/profil/email'];
        yield 'mot de passe' => ['/profil/mot-de-passe'];
    }

    public function testProfileHidesTheForbiddenLinksButStillAllowsRenaming(): void
    {
        $this->logIn($this->client, 'admin@example.com');
        $this->impersonate($this->client, $this->lea);

        $crawler = $this->client->request('GET', '/profil');
        $this->assertSame(['/profil/modifier'], $crawler->filter('main ul a')->extract(['href']));
        $this->client->clickLink('Modifier mon nom');
        $this->client->submitForm('Enregistrer', ['profile[name]' => 'Léa Martin']);

        $this->assertSame('Léa Martin', $this->findMember('lea@example.com')->getName());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.impersonation', 'Vous voyez le site en tant que Léa Martin.');
    }

    public function testAdminHasOnlyTheRightsOfTheMember(): void
    {
        $hugo = $this->createMember('hugo@example.com');
        $this->logIn($this->client, 'responsable@example.com');
        $this->impersonate($this->client, $this->lea);

        $this->assertSelectorNotExists('a[href^="/admin"]');
        foreach (['/admin/membres', '/admin/membres/'.$hugo->getId(), '/admin/membres/'.$hugo->getId().'/role'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseStatusCodeSame(403);
        }
        $this->forgePost($this->client, '/admin/membres/'.$hugo->getId().'/statut', ['status' => 'disabled']);
        $this->assertResponseStatusCodeSame(403);
        $this->assertTrue($this->findMember('hugo@example.com')->isEnabled());
    }

    /**
     * Symfony accepterait : il quitterait le premier emprunt, avec les droits de l'administrateur, pour en commencer un autre.
     */
    #[DataProvider('nestedTargets')]
    public function testImpersonationCannotBeNested(string $target): void
    {
        $this->createMember('hugo@example.com');
        $this->logIn($this->client, 'responsable@example.com');
        $this->impersonate($this->client, $this->lea);

        $this->forgePost($this->client, '/admin/emprunt', ['_switch_user' => $target]);

        $this->assertResponseStatusCodeSame(403);
        // Un refus ne met pas non plus fin à l'emprunt en cours sans prévenir.
        $this->assertLoggedInAs('lea@example.com');
        $this->assertSelectorExists('.impersonation');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nestedTargets(): iterable
    {
        yield 'autre membre' => ['hugo@example.com'];
        yield 'son propre compte' => ['responsable@example.com'];
        yield 'administrateur' => ['admin@example.com'];
        yield 'inconnu' => ['inconnu@example.com'];
    }

    public function testImpersonationCannotBeStartedByALink(): void
    {
        $this->logIn($this->client, 'admin@example.com');

        $this->client->request('GET', '/admin/emprunt?_switch_user=lea@example.com&_csrf_token=csrf-token', server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->assertResponseStatusCodeSame(405);
        $this->assertLoggedInAs('admin@example.com');

        $this->client->request('GET', '/?_switch_user=lea@example.com');
        $this->assertResponseIsSuccessful();
        $this->assertLoggedInAs('admin@example.com');

        $this->client->request('POST', '/admin/emprunt', ['_switch_user' => 'lea@example.com']);
        $this->assertResponseStatusCodeSame(403);
        $this->assertLoggedInAs('admin@example.com');

        // Le jeton recopié depuis un autre site ne suffit pas.
        $this->client->request('POST', '/admin/emprunt', ['_switch_user' => 'lea@example.com', '_csrf_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'https://autre.example.com', 'HTTP_REFERER' => 'https://autre.example.com/']);
        $this->assertResponseStatusCodeSame(403);
        $this->assertLoggedInAs('admin@example.com');
    }

    #[DataProvider('unknownTargets')]
    public function testUnknownOrUnreadableTargetIsForbidden(string $target): void
    {
        $this->logIn($this->client, 'admin@example.com');

        $this->forgePost($this->client, '/admin/emprunt', ['_switch_user' => $target]);

        $this->assertResponseStatusCodeSame(403);
        $this->assertLoggedInAs('admin@example.com');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownTargets(): iterable
    {
        yield 'inconnu' => ['inconnu@example.com'];
        yield 'illisible' => ["\xE9"];
        yield 'octet nul' => ["lea@example.com\0"];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('missingTargets')]
    public function testMissingTargetIsABadRequest(array $fields): void
    {
        $this->logIn($this->client, 'admin@example.com');

        $this->forgePost($this->client, '/admin/emprunt', $fields);

        $this->assertResponseStatusCodeSame(400);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function missingTargets(): iterable
    {
        yield 'absent' => [[]];
        yield 'vide' => [['_switch_user' => '']];
        yield 'tableau' => [['_switch_user' => ['lea@example.com']]];
    }

    public function testLoggingOutEndsTheWholeSession(): void
    {
        $this->logIn($this->client, 'admin@example.com', rememberMe: true);
        $this->impersonate($this->client, $this->lea);

        $this->client->submitForm('Se déconnecter');

        $this->assertResponseRedirects('/');
        $this->assertNull($this->client->getCookieJar()->get('REMEMBERME'));
        $this->assertLoggedOut();
    }

    /**
     * @param 'lea@example.com'|'admin@example.com' $email
     */
    #[DataProvider('changesDuringImpersonation')]
    public function testChangedAccountEndsTheWholeSession(string $email, string $change): void
    {
        $this->logIn($this->client, 'admin@example.com', rememberMe: true);
        $this->impersonate($this->client, $this->lea);

        $member = $this->findMember($email);
        match ($change) {
            'disable' => $member->disable(),
            'role' => $member->changeRole(Role::Admin === $member->getRole() ? Role::Member : Role::Admin),
            'password' => $member->changePassword('un autre hash'),
            default => throw new \LogicException($change),
        };
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        // Revenir ne rend pas les anciens droits : toute la session est relue avant.
        $this->forgePost($this->client, '/admin/emprunt', ['_switch_user' => '_exit']);
        $this->assertResponseRedirects('/connexion');
        $this->assertLoggedOut();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function changesDuringImpersonation(): iterable
    {
        yield 'membre désactivé' => ['lea@example.com', 'disable'];
        yield 'membre promu' => ['lea@example.com', 'role'];
        yield 'mot de passe du membre changé' => ['lea@example.com', 'password'];
        yield 'administrateur désactivé' => ['admin@example.com', 'disable'];
        yield 'administrateur rétrogradé' => ['admin@example.com', 'role'];
        yield 'mot de passe de l\'administrateur changé' => ['admin@example.com', 'password'];
    }

    /**
     * Le cookie « se souvenir de moi » reste celui de l'administrateur : fermer le navigateur met fin à l'emprunt.
     */
    public function testRememberMeBelongsToTheAdmin(): void
    {
        $this->logIn($this->client, 'admin@example.com', rememberMe: true);
        $cookie = $this->client->getCookieJar()->get('REMEMBERME')?->getValue();
        $this->assertNotNull($cookie);
        $this->impersonate($this->client, $this->lea);
        $this->assertSame($cookie, $this->client->getCookieJar()->get('REMEMBERME')?->getValue());

        $this->client->getCookieJar()->expire('MOCKSESSID');

        $this->assertLoggedInAs('admin@example.com');
        $this->assertSelectorNotExists('.impersonation');
    }

    /**
     * L'emprunt ne rajeunit pas le mot de passe saisi : au retour, les cinq minutes comptent depuis la connexion.
     */
    public function testComingBackDoesNotRenewTheRecentProof(): void
    {
        $url = '/admin/membres/'.$this->lea->getId().'/role';
        $this->logIn($this->client, 'responsable@example.com');
        $this->impersonate($this->client, $this->lea);
        static::mockTime('+200 seconds');
        $this->client->request('GET', '/profil');
        $this->client->submitForm('Revenir à mon compte');

        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        static::mockTime('+101 seconds');
        $this->client->request('GET', $url);
        $this->assertResponseRedirects('/connexion');
        // La confirmation demande bien le mot de passe du responsable.
        $this->client->followRedirect();
        $this->assertSelectorExists('input[name="_username"][value="responsable@example.com"][readonly]');
    }

    public function testLoggingInWhileImpersonatingReplacesTheWholeSession(): void
    {
        $this->logIn($this->client, 'admin@example.com');
        $this->impersonate($this->client, $this->lea);
        $session = $this->client->getCookieJar()->get('MOCKSESSID')?->getValue();

        // La même identité, mais cette fois avec son mot de passe.
        $this->logIn($this->client, 'lea@example.com');

        $this->assertNotSame($session, $this->client->getCookieJar()->get('MOCKSESSID')?->getValue());
        $this->assertLoggedInAs('lea@example.com');
        $this->assertSelectorNotExists('.impersonation');
    }

    /**
     * Par exemple un second clic, ou une page restée ouverte.
     */
    public function testComingBackTwiceIsHarmless(): void
    {
        $this->logIn($this->client, 'admin@example.com');

        $this->forgePost($this->client, '/admin/emprunt', ['_switch_user' => '_exit']);

        $this->assertResponseRedirects('/connexion');
        $this->assertLoggedInAs('admin@example.com');
    }

    private function showErrorPages(): void
    {
        $this->client->disableReboot();
        // La page d'erreur des visiteurs, et non celle des développeurs.
        static::getContainer()->get('event_dispatcher')->addListener(KernelEvents::REQUEST, static fn (RequestEvent $event) => $event->getRequest()->attributes->set('showException', false), 4096);
    }

    private function assertLoggedInAs(string $email): void
    {
        $this->client->request('GET', '/profil');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main dl', $email);
    }

    private function assertLoggedOut(): void
    {
        $this->client->request('GET', '/profil');
        $this->assertResponseRedirects('/connexion');
    }
}
