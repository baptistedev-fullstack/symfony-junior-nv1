<?php

namespace App\Tests\Controller;

use App\Entity\Member;
use App\Tests\InvisibleSpaces;
use App\Tests\MemberTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

class ProfileTest extends WebTestCase
{
    use MemberTrait;

    private const PASSWORD = 'un mot de passe solide';
    private const NEW_PASSWORD = '  une autre phrase été 🔑  ';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->clearLoginAttempts();
        $this->createMember('lea@example.com');
    }

    public function testAnonymousVisitorIsSentToLoginThenBack(): void
    {
        $this->client->request('GET', '/profil/modifier');
        $this->assertResponseRedirects('/connexion');

        $this->logIn($this->client);

        $this->assertResponseRedirects('http://localhost/profil/modifier');
    }

    public function testProfileLinksToEachChange(): void
    {
        $this->logIn($this->client);

        $this->client->request('GET', '/profil');

        foreach (['/profil/modifier', '/profil/email', '/profil/mot-de-passe'] as $url) {
            $this->assertSelectorExists('main a[href="'.$url.'"]');
        }
    }

    public function testNameCanBeChanged(): void
    {
        $this->logIn($this->client);

        $this->changeName(' Léa Martin ');

        $this->assertResponseRedirects('/profil', 303);
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.flash-success[role="status"]', 'Profil modifié.');
        $this->assertSelectorTextContains('header', 'Léa Martin');
        $this->assertSelectorTextContains('main dl', 'Léa Martin');
        // Le message n'est montré qu'une fois.
        $this->client->request('GET', '/profil');
        $this->assertSelectorNotExists('.flash');
    }

    public function testSameNameChangesNothing(): void
    {
        $this->logIn($this->client, rememberMe: true);
        $cookies = $this->cookies();

        $this->changeName(' Lea ');

        $this->assertNothingChanged($cookies);
    }

    public function testInvalidFormDoesNotChangeTheDisplayedName(): void
    {
        $this->logIn($this->client);

        $crawler = $this->changeName('X');

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['Erreur : Le nom doit contenir entre 2 et 50 caractères.'], $this->errors($crawler));
        $this->assertInputValueSame('profile[name]', 'X');
        $this->assertSelectorTextSame('header .member-name', 'Lea');
        $this->assertNotNull($this->findMember('lea@example.com'));
        $this->assertSame('Lea', $this->findMember('lea@example.com')->getName());
    }

    public function testEmailCanBeChangedAndMemberStaysLoggedIn(): void
    {
        $this->logIn($this->client);

        $this->changeEmail(' Lea.Martin@Example.com ');

        $this->assertResponseRedirects('/profil', 303);
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.flash-success', 'Adresse email modifiée.');
        $this->assertSelectorTextContains('main dl', 'lea.martin@example.com');
        // Deux requêtes plus tard, la session relue porte bien la nouvelle adresse.
        $this->client->request('GET', '/profil');
        $this->assertResponseIsSuccessful();

        $this->client->submitForm('Se déconnecter');
        $this->logIn($this->client, 'lea@example.com');
        $this->assertResponseRedirects('/connexion');
        $this->logIn($this->client, 'lea.martin@example.com');
        $this->assertResponseRedirects('/profil');
    }

    public function testEmailChangeClosesTheOtherSessions(): void
    {
        $other = $this->otherDevice();
        $this->logIn($this->client);

        $this->changeEmail('nouvelle@example.com');

        $this->assertIsLoggedOut($other);
    }

    public function testEmailOfAnotherMemberIsRefused(): void
    {
        $this->createMember('hugo@example.com');
        $this->logIn($this->client);

        $crawler = $this->changeEmail(' HUGO@example.com ');

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['Erreur : Un compte existe déjà avec cette adresse.'], $this->errors($crawler));
        $this->assertNotNull($this->findMember('lea@example.com'));
    }

    #[DataProvider('ownEmail')]
    public function testOwnCurrentEmailChangesNothing(string $email): void
    {
        $this->logIn($this->client, rememberMe: true);
        $cookies = $this->cookies();

        $this->changeEmail($email);

        $this->assertNothingChanged($cookies);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ownEmail(): iterable
    {
        yield 'telle quelle' => ['lea@example.com'];
        yield 'majuscules et espaces' => [' LEA@example.com '];
    }

    #[DataProvider('invalidEmails')]
    public function testInvalidEmailIsRefused(string $email, string $message): void
    {
        $this->logIn($this->client);

        $crawler = $this->changeEmail($email);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['Erreur : '.$message], $this->errors($crawler));
        $this->assertNotNull($this->findMember('lea@example.com'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidEmails(): iterable
    {
        yield 'vide' => ['', 'Indiquez votre adresse email.'];
        yield 'mal formée' => ['pas-un-email', 'Cette adresse email n\'est pas valide.'];
        yield 'trop longue' => [str_repeat('a', 170).'@example.com', 'Cette adresse email n\'est pas valide.'];
        yield 'illisible' => ["a\xE9@example.com", 'Cette adresse email n\'est pas valide.'];
        yield 'octet nul' => ["a\0b@example.com", 'Cette adresse email n\'est pas valide.'];
    }

    #[DataProviderExternal(InvisibleSpaces::class, 'all')]
    public function testInvisibleSpaceAroundTheEmailIsRefused(string $space): void
    {
        $this->logIn($this->client);

        $crawler = $this->changeEmail('nouvelle@example.com'.$space);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['Erreur : Cette adresse email n\'est pas valide.'], $this->errors($crawler));
    }

    public function testEmailTakenAtTheLastMomentIsRefusedAndMemberStaysLoggedIn(): void
    {
        $this->logIn($this->client);
        $form = $this->client->request('GET', '/profil/email')->selectButton('Changer mon adresse email')->form(['email_change[email]' => 'nouvelle@example.com']);
        // Le même noyau sert l'envoi : l'écouteur ajouté ici y sera donc encore.
        $this->client->disableReboot();
        $rival = new class {
            public function onFlush(OnFlushEventArgs $event): void
            {
                // La validation est passée : une autre personne prend l'adresse juste avant l'enregistrement.
                $event->getObjectManager()->getConnection()->insert('member', [
                    'email' => 'nouvelle@example.com', 'name' => 'Rivale', 'password' => 'x', 'role' => 'ROLE_USER', 'enabled' => 'true', 'registered_at' => '2026-12-16 00:00:00',
                ]);
            }
        };
        static::getContainer()->get(EntityManagerInterface::class)->getEventManager()->addEventListener(Events::onFlush, $rival);

        $crawler = $this->client->submit($form);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['Erreur : Un compte existe déjà avec cette adresse.'], $this->errors($crawler));
        $this->client->enableReboot();
        // La session a gardé l'ancienne adresse : sinon cette requête déconnecterait la personne.
        $this->client->request('GET', '/profil');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main dl', 'lea@example.com');
    }

    public function testPasswordChangeClosesTheOtherSessions(): void
    {
        $other = $this->otherDevice();
        $this->logIn($this->client);

        $this->changePassword(self::NEW_PASSWORD);

        $this->assertResponseRedirects('/profil', 303);
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('.flash-success', 'Mot de passe modifié. Vos autres appareils sont déconnectés.');
        $this->client->request('GET', '/profil');
        $this->assertResponseIsSuccessful();
        $this->assertIsLoggedOut($other);

        $this->client->getCookieJar()->clear();
        $this->logIn($this->client, password: self::PASSWORD);
        $this->assertResponseRedirects('/connexion');
        $this->logIn($this->client, password: self::NEW_PASSWORD);
        $this->assertResponseRedirects('/profil');
    }

    /**
     * Les deux navigateurs partagent la même session : la mise à jour faite pour l'un servirait à l'autre.
     */
    #[DataProvider('credentialChanges')]
    public function testCopiedSessionIsClosed(string $change, string $value, string $flash): void
    {
        $this->logIn($this->client);
        $copy = $this->copySession($this->client);

        $this->{$change}($value);

        $this->assertIsLoggedOut($copy);
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('.flash-success', $flash);
        // La page sensible reste ouverte à l'auteur : la preuve récente a suivi la session.
        $this->client->request('GET', '/profil/email');
        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function credentialChanges(): iterable
    {
        yield 'email' => ['changeEmail', 'nouvelle@example.com', 'Adresse email modifiée.'];
        yield 'mot de passe' => ['changePassword', self::NEW_PASSWORD, 'Mot de passe modifié. Vos autres appareils sont déconnectés.'];
    }

    public function testPasswordFieldAsksForANewPassword(): void
    {
        $this->logIn($this->client);

        $this->client->request('GET', '/profil/mot-de-passe');

        $this->assertSelectorTextSame('label[for="new_password_password_first"]', 'Nouveau mot de passe');
        $this->assertSelectorTextContains('#new_password_password_first_help', 'Au moins 12 caractères');
    }

    public function testPasswordChangeCancelsRememberMeElsewhere(): void
    {
        $other = $this->otherDevice(rememberMe: true);
        $this->logIn($this->client, rememberMe: true);

        $this->changePassword(self::NEW_PASSWORD);

        $other->getCookieJar()->expire('MOCKSESSID');
        $this->assertIsLoggedOut($other);
    }

    /**
     * Les cookies déjà émis ne valent plus rien : celui de la personne est refait, sans quoi son choix serait perdu en silence.
     */
    #[DataProvider('identityChanges')]
    public function testAuthorIsStillRememberedOnlyIfTheyAskedFor(string $change, string $value, bool $rememberMe): void
    {
        $this->logIn($this->client, rememberMe: $rememberMe);

        $this->{$change}($value);

        $this->assertResponseRedirects('/profil', 303);
        $this->client->getCookieJar()->expire('MOCKSESSID');
        $this->client->request('GET', '/profil');
        $this->assertResponseStatusCodeSame($rememberMe ? 200 : 302);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function identityChanges(): iterable
    {
        yield 'email, case cochée' => ['changeEmail', 'nouvelle@example.com', true];
        yield 'email, case vide' => ['changeEmail', 'nouvelle@example.com', false];
        yield 'mot de passe, case cochée' => ['changePassword', self::NEW_PASSWORD, true];
        yield 'mot de passe, case vide' => ['changePassword', self::NEW_PASSWORD, false];
    }

    #[DataProvider('invalidPasswords')]
    public function testInvalidPasswordIsRefused(string $first, string $second, string $message): void
    {
        $this->logIn($this->client);

        $crawler = $this->changePassword($first, $second);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['Erreur : '.$message], $this->errors($crawler));
        $this->assertInputValueSame('new_password[password][first]', '');
        $this->client->getCookieJar()->clear();
        $this->logIn($this->client);
        $this->assertResponseRedirects('/profil');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidPasswords(): iterable
    {
        yield 'vide' => ['', '', 'Choisissez un mot de passe.'];
        yield 'trop court' => ['Court-2026!', 'Court-2026!', 'Le mot de passe doit contenir au moins 12 caractères.'];
        yield 'trop simple' => ['aaaaaaaaaaaaaa', 'aaaaaaaaaaaaaa', 'Ce mot de passe est trop facile à deviner.'];
        yield 'trop long' => [str_repeat('éàùçôî', 350), str_repeat('éàùçôî', 350), 'Le mot de passe est trop long.'];
        yield 'illisible' => ["une phrase de pass\xE9 2026", "une phrase de pass\xE9 2026", 'Ce champ contient des caractères non autorisés.'];
        yield 'différents' => [self::NEW_PASSWORD, trim(self::NEW_PASSWORD), 'Les deux mots de passe ne sont pas identiques.'];
    }

    private function changeName(string $name): Crawler
    {
        $this->client->request('GET', '/profil/modifier');

        return $this->client->submitForm('Enregistrer', ['profile[name]' => $name]);
    }

    private function changeEmail(string $email): Crawler
    {
        $this->client->request('GET', '/profil/email');

        return $this->client->submitForm('Changer mon adresse email', ['email_change[email]' => $email]);
    }

    private function changePassword(string $first, ?string $second = null): Crawler
    {
        $this->client->request('GET', '/profil/mot-de-passe');

        return $this->client->submitForm('Changer mon mot de passe', [
            'new_password[password][first]' => $first,
            'new_password[password][second]' => $second ?? $first,
        ]);
    }

    /**
     * @return array<string, string|null>
     */
    private function cookies(): array
    {
        $jar = $this->client->getCookieJar();

        return ['session' => $jar->get('MOCKSESSID')?->getValue(), 'souvenir' => $jar->get('REMEMBERME')?->getValue()];
    }

    /**
     * @param array<string, string|null> $cookies
     */
    private function assertNothingChanged(array $cookies): void
    {
        $this->assertResponseRedirects('/profil', 303);
        $this->assertSame($cookies, $this->cookies());
        // Le cookie refait dans la même seconde serait identique : on vérifie qu'aucun n'est envoyé.
        $this->assertResponseNotHasCookie('REMEMBERME');
        $this->client->followRedirect();
        $this->assertSelectorNotExists('.flash');
    }

    /**
     * Un second navigateur, avec ses propres cookies, où la même personne est déjà connectée.
     */
    private function otherDevice(bool $rememberMe = false): KernelBrowser
    {
        $other = new KernelBrowser($this->client->getKernel());
        $this->logIn($other, rememberMe: $rememberMe);
        $other->request('GET', '/profil');
        $this->assertSame(200, $other->getResponse()->getStatusCode());

        return $other;
    }

    private function assertIsLoggedOut(KernelBrowser $client): void
    {
        $client->request('GET', '/profil');
        $this->assertTrue($client->getResponse()->isRedirect('http://localhost/connexion') || $client->getResponse()->isRedirect('/connexion'));
    }

    /**
     * @return list<string>
     */
    private function errors(Crawler $crawler): array
    {
        return $crawler->filter('.form-errors li')->each(static fn (Crawler $error): string => $error->text());
    }

    private function findMember(string $email): ?Member
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->getRepository(Member::class)->findOneBy(['email' => $email]);
    }
}
