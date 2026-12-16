<?php

namespace App\Tests\Controller;

use App\Tests\MemberTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;

class ErrorPageTest extends WebTestCase
{
    use MemberTrait;

    public function testNotFoundPageIsInFrench(): void
    {
        $client = static::createClient(['debug' => false]);

        $crawler = $client->request('GET', '/cette-page-n-existe-pas');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSelectorTextContains('h1', 'Cette page n\'existe pas.');
        $this->assertSame('/', $crawler->filter('main a')->attr('href'));
        // Elle garde la mise en page du site.
        $this->assertSelectorExists('header nav');
    }

    public function testNotFoundPageDoesNotOfferToLogInToALoggedInMember(): void
    {
        $client = static::createClient(['debug' => false]);
        $this->clearLoginAttempts();
        $this->createMember('lea@example.com');
        $this->logIn($client);

        $client->request('GET', '/cette-page-n-existe-pas');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSelectorNotExists('a[href="/connexion"]');
    }

    #[DataProvider('refusedRequests')]
    public function testOtherErrorsAreInFrench(string $method, string $url, int $status): void
    {
        $client = static::createClient(['debug' => false]);

        $crawler = $client->request($method, $url);

        $this->assertResponseStatusCodeSame($status);
        $this->assertSelectorTextContains('h1', 'Une erreur est survenue.');
        $this->assertSame('/', $crawler->filter('a')->attr('href'));
        $html = (string) $client->getResponse()->getContent();
        foreach (['Exception', 'Method Not Allowed', 'Forbidden', 'CSRF', 'Symfony', 'vendor/', 'Stack'] as $detail) {
            $this->assertStringNotContainsString($detail, $html);
        }
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function refusedRequests(): iterable
    {
        yield 'déconnexion sans jeton' => ['POST', '/deconnexion', 403];
        yield 'déconnexion par un lien' => ['GET', '/deconnexion', 405];
        yield 'envoi vers l\'accueil' => ['POST', '/', 405];
    }

    /**
     * On rend le gabarit directement, comme le fait le gestionnaire d'erreurs pour tout code sans gabarit propre :
     * aucune page du site ne répond 500.
     */
    public function testGenericTemplateIsStandaloneAndIsUsedForServerErrors(): void
    {
        $twig = static::getContainer()->get(Environment::class);

        $html = $twig->render('@Twig/Exception/error.html.twig', ['status_code' => 500, 'status_text' => 'Internal Server Error', 'exception' => new \RuntimeException('secret technique')]);

        $this->assertStringContainsString('Une erreur est survenue.', $html);
        $this->assertStringNotContainsString('secret technique', $html);
        $this->assertStringNotContainsString('Internal Server Error', $html);
        // Autonome : ni feuille de style ni script externes, qui pourraient eux-mêmes échouer.
        $this->assertStringNotContainsString('<link', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('<html lang="fr">', $html);
    }
}
