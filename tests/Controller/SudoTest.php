<?php

namespace App\Tests\Controller;

use App\Entity\Member;
use App\Security\Role;
use App\Tests\MemberTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Les pages sensibles demandent un mot de passe saisi depuis moins de cinq minutes.
 * L'heure est figée à l'heure réelle, et non à une date choisie : le navigateur de test jetterait un cookie déjà expiré.
 */
class SudoTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use MemberTrait;

    private const PASSWORD = 'un mot de passe solide';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        static::mockTime();
        $this->client = static::createClient();
        $this->clearLoginAttempts();
        $this->createMember('lea@example.com');
    }

    #[DataProvider('sensitivePages')]
    public function testSensitivePageIsOpenRightAfterLogin(string $url): void
    {
        $this->logIn($this->client);

        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
    }

    #[DataProvider('sensitivePages')]
    public function testSensitivePageAsksForThePasswordAfterFiveMinutes(string $url): void
    {
        $this->logIn($this->client);

        static::mockTime('+300 seconds');
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        static::mockTime('+1 second');
        $this->client->request('GET', $url);
        $this->assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        $this->assertConfirmationIsAsked();

        $this->confirm();
        $this->assertResponseRedirects('http://localhost'.$url);
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sensitivePages(): iterable
    {
        yield 'adresse email' => ['/profil/email'];
        yield 'mot de passe' => ['/profil/mot-de-passe'];
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('sensitiveForms')]
    public function testExpiredPostChangesNothing(string $url, string $button, array $fields): void
    {
        $this->logIn($this->client);
        $form = $this->client->request('GET', $url)->selectButton($button)->form($fields);

        static::mockTime('+301 seconds');
        $this->client->submit($form);

        $this->assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        $this->assertConfirmationIsAsked();
        $member = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Member::class)->findOneBy(['email' => 'lea@example.com']);
        $this->assertNotNull($member);
        $this->assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($member, self::PASSWORD));
        // Symfony ne rejoue pas un envoi : la personne arrive sur son profil et recommence.
        $this->confirm();
        $this->assertResponseRedirects('/profil');
    }

    /**
     * @return iterable<string, array{string, string, array<string, string>}>
     */
    public static function sensitiveForms(): iterable
    {
        yield 'adresse email' => ['/profil/email', 'Changer mon adresse email', ['email_change[email]' => 'nouvelle@example.com']];
        yield 'mot de passe' => ['/profil/mot-de-passe', 'Changer mon mot de passe', [
            'new_password[password][first]' => 'une autre phrase 2026',
            'new_password[password][second]' => 'une autre phrase 2026',
        ]];
    }

    /**
     * @param list<string> $passwords
     */
    #[DataProvider('confirmationAttempts')]
    public function testRememberedVisitorMustConfirm(array $passwords): void
    {
        $this->logIn($this->client, rememberMe: true);
        $this->closeBrowser();

        $this->client->request('GET', '/profil/email');
        $this->assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        $this->assertConfirmationIsAsked();
        foreach ($passwords as $password) {
            $this->confirm($password);
            $this->client->followRedirect();
        }
        $this->assertRouteSame('app_profile_email');

        // La case n'est pas proposée, mais le choix fait à la connexion est gardé.
        $this->closeBrowser();
        $this->client->request('GET', '/profil');
        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function confirmationAttempts(): iterable
    {
        yield 'du premier coup' => [[self::PASSWORD]];
        // Symfony efface le cookie à chaque échec.
        yield 'après deux erreurs' => [['erreur', 'encore une erreur', self::PASSWORD]];
    }

    /**
     * Sinon, la copie profiterait de la preuve récente sans connaître le mot de passe.
     */
    public function testCopiedSessionDoesNotInheritTheConfirmation(): void
    {
        $this->logIn($this->client);
        $copy = $this->copySession($this->client);
        $this->askForConfirmation();

        $this->confirm();

        $this->assertResponseRedirects('http://localhost/profil/email');
        $this->assertCount(1, $this->sessionCookies(), 'La session doit être renouvelée une seule fois.');
        $copy->request('GET', '/profil/email');
        $this->assertTrue($copy->getResponse()->isRedirect());
        $copy->request('GET', '/profil');
        $this->assertTrue($copy->getResponse()->isRedirect());
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testConfirmingDoesNotRememberSomeoneWhoDidNotAsk(): void
    {
        $this->logIn($this->client);
        $this->askForConfirmation();

        $this->confirm();

        $this->assertNull($this->client->getCookieJar()->get('REMEMBERME'));
    }

    public function testMistypedPasswordKeepsAskingForConfirmation(): void
    {
        $this->logIn($this->client);
        $this->askForConfirmation();

        $this->confirm('mauvais mot de passe');

        $this->assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.form-errors[role="alert"]', 'Identifiants invalides.');
        $this->assertConfirmationIsAsked();
        $this->confirm();
        $this->assertResponseRedirects('http://localhost/profil/email');
    }

    public function testAbandonedConfirmationIsForgotten(): void
    {
        $this->logIn($this->client);
        $this->askForConfirmation();

        $this->client->request('GET', '/connexion');
        $this->assertOrdinaryLoginIsShown();

        // Une nouvelle demande affiche de nouveau la confirmation.
        $this->client->request('GET', '/profil/email');
        $this->client->followRedirect();
        $this->assertConfirmationIsAsked();
    }

    public function testFinishedConfirmationIsForgotten(): void
    {
        $this->logIn($this->client);
        $oldForm = $this->client->request('GET', '/connexion')->selectButton('Se connecter')->form(['_username' => 'lea@example.com', '_password' => 'erreur']);
        $this->askForConfirmation();
        $this->confirm();

        // Une ancienne page de connexion, restée ouverte dans un autre onglet.
        $this->client->submit($oldForm);
        $this->client->followRedirect();

        $this->assertOrdinaryLoginIsShown();
    }

    public function testConfirmingAsAnotherMemberIsAnOrdinaryLogin(): void
    {
        $this->createMember('hugo@example.com');
        $this->logIn($this->client);
        $crawler = $this->askForConfirmation();
        $form = $crawler->selectButton('Confirmer')->form(['_password' => self::PASSWORD]);

        // Impossible depuis la page, dont le champ est en lecture seule : la requête est fabriquée.
        $this->client->request('POST', '/connexion', ['_username' => 'hugo@example.com', '_password' => 'erreur'] + $form->getPhpValues());
        $this->client->followRedirect();
        // La page ne propose jamais l'adresse d'un autre.
        $this->assertConfirmationIsAsked();

        $this->client->request('POST', '/connexion', ['_username' => 'hugo@example.com'] + $form->getPhpValues());
        $this->assertResponseRedirects('/profil');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main dl', 'hugo@example.com');
        $this->client->request('GET', '/connexion');
        $this->assertSelectorTextSame('h1', 'Connexion');
    }

    public function testConfirmationIsNotShownToALoggedOutVisitor(): void
    {
        $id = $this->createMember('hugo@example.com')->getId();
        $this->logIn($this->client, 'hugo@example.com');
        static::mockTime('+301 seconds');
        $this->client->request('GET', '/profil/email');

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->find(Member::class, $id)?->disable();
        $entityManager->flush();
        $this->client->followRedirect();

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Connexion');
        $this->assertSelectorExists('input[name="_username"]:not([readonly])');
    }

    #[DataProvider('ordinaryPages')]
    public function testOrdinaryPageNeverAsksAgain(string $url): void
    {
        $this->logIn($this->client);

        static::mockTime('+1 hour');
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ordinaryPages(): iterable
    {
        yield 'profil' => ['/profil'];
        yield 'nom' => ['/profil/modifier'];
    }

    /**
     * L'emprunt d'identité n'a pas encore de page : on écrit en session le jeton que Symfony y mettrait.
     */
    #[DataProvider('sensitivePages')]
    public function testSensitivePageIsForbiddenWhileImpersonating(string $url): void
    {
        $member = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Member::class)->findOneBy(['email' => 'lea@example.com']);
        $admin = $this->createMember('admin@example.com', Role::Admin);
        $token = new SwitchUserToken($member, 'main', $member->getRoles(), new UsernamePasswordToken($admin, 'main', $admin->getRoles()));
        $session = static::getContainer()->get('session.factory')->createSession();
        $session->set('_security_main', serialize($token));
        $session->save();
        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));

        // L'emprunt est bien actif : les pages ordinaires s'ouvrent au nom du membre.
        $this->client->request('GET', '/profil');
        $this->assertSelectorTextContains('main dl', 'lea@example.com');

        $this->client->disableReboot();
        // Montre la page d'erreur des visiteurs, et non celle des développeurs.
        static::getContainer()->get('event_dispatcher')->addListener(KernelEvents::REQUEST, static fn (RequestEvent $event) => $event->getRequest()->attributes->set('showException', false), 4096);
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, $url);
            $this->assertResponseStatusCodeSame(403);
            $this->assertSelectorTextSame('h1', 'Action impossible pendant un emprunt d\'identité.');
        }
    }

    private function askForConfirmation(): Crawler
    {
        static::mockTime('+301 seconds');
        $this->client->request('GET', '/profil/email');
        $crawler = $this->client->followRedirect();
        $this->assertConfirmationIsAsked();

        return $crawler;
    }

    private function confirm(string $password = self::PASSWORD): void
    {
        $this->client->submitForm('Confirmer', ['_password' => $password]);
    }

    /**
     * @return list<string> les cookies de session envoyés par la dernière réponse
     */
    private function sessionCookies(): array
    {
        return array_values(array_filter(
            $this->client->getResponse()->headers->all('set-cookie'),
            static fn (?string $cookie): bool => str_starts_with((string) $cookie, 'MOCKSESSID='),
        ));
    }

    private function closeBrowser(): void
    {
        $this->client->getCookieJar()->expire('MOCKSESSID');
    }

    private function assertConfirmationIsAsked(): void
    {
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Confirmez votre mot de passe');
        $this->assertSelectorTextContains('main', 'Cette action est sensible : saisissez de nouveau votre mot de passe.');
        $this->assertSelectorExists('input[name="_username"][value="lea@example.com"][readonly]');
        $this->assertSelectorNotExists('input[type="checkbox"]');
        $this->assertSelectorTextSame('main button', 'Confirmer');
    }

    private function assertOrdinaryLoginIsShown(): void
    {
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Connexion');
        $this->assertSelectorTextContains('main', 'Vous êtes déjà connecté avec l\'adresse lea@example.com.');
        $this->assertSelectorExists('input[name="_username"]:not([readonly])');
        $this->assertSelectorExists('input[type="checkbox"][name="_remember_me"]');
        $this->assertSelectorTextSame('main button', 'Se connecter');
    }
}
