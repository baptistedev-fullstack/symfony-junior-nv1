<?php

namespace App\Tests\Controller;

use App\Repository\MemberRepository;
use App\Tests\InvisibleSpaces;
use App\Tests\MemberTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

class LoginTest extends WebTestCase
{
    use MemberTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->clearLoginAttempts();
    }

    #[DataProvider('equivalentEmails')]
    public function testLogin(string $email): void
    {
        $this->createMember('lea@example.com');

        $this->logIn($this->client, $email);

        $this->assertResponseRedirects('/profil');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'lea@example.com');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function equivalentEmails(): iterable
    {
        yield 'tel quel' => ['lea@example.com'];
        yield 'majuscules et espaces' => [' Lea@Example.COM '];
    }

    #[DataProvider('passwords')]
    public function testPasswordIsUsedExactlyAsTyped(string $password, string $almost): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', [
            'registration[name]' => 'Léa',
            'registration[email]' => 'lea@example.com',
            'registration[password][first]' => $password,
            'registration[password][second]' => $password,
        ]);
        $this->assertResponseRedirects('/profil', 303);
        $this->client->getCookieJar()->clear();

        $this->logIn($this->client, 'lea@example.com', $almost);
        $this->assertLoginIsRefused('Identifiants invalides.');

        $this->logIn($this->client, 'lea@example.com', $password);
        $this->assertResponseRedirects('/profil');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function passwords(): iterable
    {
        yield 'espaces aux bords' => ['  espaces aux bords  ', 'espaces aux bords'];
        yield 'accents' => ['pâte à crêpes été', 'pate a crepes ete'];
        yield 'emoji' => ['clé 🔑 de la maison', 'clé  de la maison'];
        yield 'octet nul' => ["avant le nul\0après le nul", 'avant le nul'];
        yield 'plus de 72 octets' => [str_repeat('abcdefgh', 9).'fin', str_repeat('abcdefgh', 9)];
        yield '4096 octets' => [str_repeat('abcdefgh', 512), str_repeat('abcdefgh', 512).'i'];
    }

    public function testWrongPasswordAndUnknownEmailGiveTheSameMessage(): void
    {
        $this->createMember('lea@example.com');

        foreach (['lea@example.com', 'inconnu@example.com'] as $email) {
            $this->logIn($this->client, $email, 'mauvais mot de passe');
            $this->assertLoginIsRefused('Identifiants invalides.');
            // L'adresse reste dans le champ, le mot de passe non.
            $this->assertInputValueSame('_username', $email);
            $this->assertInputValueSame('_password', '');
        }
    }

    public function testSixthAttemptIsBlockedEvenWithTheRightPassword(): void
    {
        $this->createMember('lea@example.com');
        $this->createMember('hugo@example.com');

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->logIn($this->client, 'lea@example.com', 'mauvais mot de passe');
            $this->assertLoginIsRefused('Identifiants invalides.');
        }

        $this->logIn($this->client, 'LEA@example.com');
        $this->assertLoginIsRefused('Trop de tentatives');
        $this->assertSelectorTextContains('.form-errors', '15 minutes');

        $this->logIn($this->client, 'hugo@example.com');
        $this->assertResponseRedirects('/profil');
    }

    #[DataProviderExternal(InvisibleSpaces::class, 'all')]
    public function testInvisibleSpaceDoesNotOpenTheAccount(string $space): void
    {
        $this->createMember('lea@example.com');

        $this->logIn($this->client, $space.'lea@example.com');

        $this->assertLoginIsRefused('Identifiants invalides.');
    }

    /**
     * Sinon, il suffirait de changer l'écriture de l'adresse pour avoir de nouveaux essais.
     */
    public function testIdentifiersOfTheSameMemberShareTheSameCounter(): void
    {
        $member = $this->createMember('karl.weiss@example.com');
        $repository = static::getContainer()->get(MemberRepository::class);
        $limiter = static::getContainer()->get('security.login_throttling.main.limiter');

        // U+212A est le signe kelvin, dont la minuscule est un « k » ordinaire.
        $identifiers = ['KARL.Weiss@Example.COM', "\u{212A}arl.weiss@example.com"];
        $spaces = [' ', "\t", "\n", "\r", "\v", ...array_column([...InvisibleSpaces::all()], 0)];
        foreach ($spaces as $space) {
            array_push($identifiers, $space.'karl.weiss@example.com', 'karl.weiss@example.com'.$space);
        }

        $shared = 0;
        foreach ($identifiers as $identifier) {
            if ($member !== $repository->loadUserByIdentifier($identifier)) {
                continue;
            }
            ++$shared;
            $this->clearLoginAttempts();
            for ($attempt = 1; $attempt <= 5; ++$attempt) {
                $limiter->consume($this->loginRequest($identifier));
            }
            $this->assertSame(0, $limiter->peek($this->loginRequest('karl.weiss@example.com'))->getRemainingTokens(), json_encode($identifier));
        }
        // Les deux casses, et les cinq espaces ordinaires de chaque côté.
        $this->assertSame(12, $shared);
    }

    public function testDisabledMemberCannotLogIn(): void
    {
        $this->createMember('lea@example.com', enabled: false);

        $this->logIn($this->client, 'lea@example.com');
        $this->assertLoginIsRefused('Ce compte est désactivé. Contactez un responsable.');

        // Sans le bon mot de passe, rien ne dit que le compte existe.
        $this->logIn($this->client, 'lea@example.com', 'mauvais mot de passe');
        $this->assertLoginIsRefused('Identifiants invalides.');
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('unreadableCredentials')]
    public function testUnreadableCredentialsNeverGiveA500(array $fields, int $status): void
    {
        $this->createMember('lea@example.com');
        $token = $this->client->request('GET', '/connexion')->filter('input[name="_csrf_token"]')->attr('value');

        $this->client->request('POST', '/connexion', $fields + ['_csrf_token' => $token]);

        $this->assertResponseStatusCodeSame($status);
        if (302 === $status) {
            $this->assertLoginIsRefused('Identifiants invalides.');
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function unreadableCredentials(): iterable
    {
        yield 'email en tableau' => [['_username' => ['lea@example.com'], '_password' => 'x'], 400];
        yield 'mot de passe en tableau' => [['_username' => 'lea@example.com', '_password' => ['x']], 400];
        yield 'email absent' => [['_password' => 'x'], 400];
        // Symfony traite un mot de passe absent comme un mot de passe vide.
        yield 'mot de passe absent' => [['_username' => 'lea@example.com'], 302];
        foreach (['UTF-8 invalide' => "\xE9", 'octet nul' => "\0", 'octet nul au milieu' => "a\0b", '5000 caractères' => str_repeat('a', 5000)] as $label => $value) {
            yield 'email : '.$label => [['_username' => $value, '_password' => 'x'], 302];
            yield 'mot de passe : '.$label => [['_username' => 'lea@example.com', '_password' => $value], 302];
        }
    }

    public function testLoginNeedsAToken(): void
    {
        $this->createMember('lea@example.com');
        $this->client->request('GET', '/connexion');

        $this->client->request('POST', '/connexion', ['_username' => 'lea@example.com', '_password' => 'un mot de passe solide']);

        $this->assertLoginIsRefused('Jeton CSRF invalide.');
    }

    public function testLoginPageStaysUsableForALoggedInMember(): void
    {
        $this->createMember('lea@example.com');
        $this->logIn($this->client);

        $this->client->request('GET', '/connexion');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Vous êtes déjà connecté avec l\'adresse lea@example.com.');
        $this->assertSelectorExists('main a[href="/profil"]');
        // Une confirmation du mot de passe passera par cette même page.
        $this->assertSelectorExists('input[name="_username"][autocomplete="username"]');
        $this->assertSelectorExists('input[name="_password"][autocomplete="current-password"]');
        $this->logIn($this->client);
        $this->assertResponseRedirects('/profil');
    }

    public function testLogoutNeedsAPostAndAToken(): void
    {
        $this->createMember('lea@example.com');
        $this->logIn($this->client);

        $this->client->request('GET', '/deconnexion');
        $this->assertResponseStatusCodeSame(405);

        $this->client->request('POST', '/deconnexion');
        $this->assertResponseStatusCodeSame(403);

        // Le jeton recopié depuis un autre site ne suffit pas : l'origine est vérifiée.
        $token = $this->client->request('GET', '/profil')->filter('form[action="/deconnexion"] input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/deconnexion', ['_csrf_token' => $token], server: ['HTTP_ORIGIN' => 'https://autre.example.com', 'HTTP_REFERER' => 'https://autre.example.com/']);
        $this->assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/profil');
        $this->assertResponseIsSuccessful();

        $this->client->submitForm('Se déconnecter');
        $this->assertResponseRedirects('/');
        $this->client->request('GET', '/profil');
        $this->assertResponseRedirects('/connexion');
    }

    private function loginRequest(string $identifier): Request
    {
        $request = Request::create('/connexion', 'POST');
        $request->attributes->set(SecurityRequestAttributes::LAST_USERNAME, $identifier);

        return $request;
    }

    private function assertLoginIsRefused(string $message): void
    {
        $this->assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorCount(1, '.form-errors li');
        $this->assertSelectorTextContains('.form-errors[role="alert"]', $message);
        // La page est neuve : le bouton n'est pas resté bloqué par l'envoi précédent.
        $this->assertSelectorNotExists('[aria-disabled], [disabled], form[data-submitted]');
    }
}
