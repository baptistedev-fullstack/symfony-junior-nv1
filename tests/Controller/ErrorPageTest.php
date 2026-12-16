<?php

namespace App\Tests\Controller;

use App\Security\Role;
use App\Tests\MemberTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

class ErrorPageTest extends WebTestCase
{
    use MemberTrait;

    public function testNotFoundPageIsInFrench(): void
    {
        $client = $this->createClientWithErrorPages();

        $crawler = $client->request('GET', '/cette-page-n-existe-pas');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSelectorTextContains('h1', 'Cette page n\'existe pas.');
        $this->assertSame('/', $crawler->filter('main a')->attr('href'));
        // Elle garde la mise en page du site.
        $this->assertSelectorExists('header nav');
        $this->assertSelectorNotExists('.impersonation');
    }

    public function testNotFoundPageDoesNotOfferToLogInToALoggedInMember(): void
    {
        $client = $this->createClientWithErrorPages();
        $this->clearLoginAttempts();
        $this->createMember('lea@example.com');
        $this->logIn($client);

        $client->request('GET', '/cette-page-n-existe-pas');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSelectorNotExists('a[href="/connexion"]');
    }

    public function testNotFoundPageLeavesTheFlashForTheNextPage(): void
    {
        $client = $this->createClientWithErrorPages();
        $this->clearLoginAttempts();
        $this->createMember('lea@example.com');
        $this->logIn($client);
        $client->request('GET', '/profil/modifier');
        $client->submitForm('Enregistrer', ['profile[name]' => 'Léa Martin']);

        // Par exemple une image manquante, demandée avant la page suivante.
        $client->request('GET', '/cette-page-n-existe-pas');
        $this->assertResponseStatusCodeSame(404);
        $this->assertSelectorNotExists('.flash');

        $client->request('GET', '/profil');
        $this->assertSelectorTextSame('.flash-success', 'Profil modifié.');
    }

    public function testNotFoundPageShowsTheImpersonation(): void
    {
        $client = $this->createClientWithErrorPages();
        $this->clearLoginAttempts();
        $member = $this->createMember('lea@example.com');
        $this->createMember('admin@example.com', Role::Admin);
        $this->logIn($client, 'admin@example.com');
        $this->impersonate($client, $member);

        $client->request('GET', '/cette-page-n-existe-pas');

        $this->assertResponseStatusCodeSame(404);
        $this->assertSelectorTextContains('.impersonation', 'Vous voyez le site en tant que Lea.');
        $client->submitForm('Revenir à mon compte');
        $this->assertResponseRedirects('/admin/membres/'.$member->getId());
    }

    #[DataProvider('refusedRequests')]
    public function testOtherErrorsAreInFrench(string $method, string $url, int $status): void
    {
        $client = $this->createClientWithErrorPages();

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

    /**
     * Montre les pages d'erreur des visiteurs, et non la page d'exception des développeurs.
     *
     * Avec createClient(['debug' => false]), Symfony ne relirait ni les gabarits ni les routes modifiés :
     * ces tests resteraient verts sur une ancienne version du site.
     */
    private function createClientWithErrorPages(): KernelBrowser
    {
        $client = static::createClient();
        // Le même noyau sert toutes les requêtes, sinon l'écouteur disparaîtrait après la première.
        $client->disableReboot();
        static::getContainer()->get('event_dispatcher')->addListener(
            KernelEvents::REQUEST,
            static fn (RequestEvent $event) => $event->getRequest()->attributes->set('showException', false),
            4096,
        );

        return $client;
    }
}
