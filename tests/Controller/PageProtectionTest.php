<?php

namespace App\Tests\Controller;

use App\Tests\MemberTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * Symfony laisse une nouvelle page ouverte à tous tant que rien ne la protège : ce test oblige à choisir.
 */
class PageProtectionTest extends WebTestCase
{
    use MemberTrait;

    /** Les seules pages ouvertes aux visiteurs. Y ajouter une route est une décision de sécurité. */
    private const PUBLIC_ROUTES = ['app_home', 'app_register', 'app_login', 'app_logout'];

    /** Outils de développement de Symfony, absents en production. */
    private const TOOL_ROUTES = '/^_(profiler|wdt|preview_error)(_|$)/';

    /** Une route sans méthode déclarée répond à toutes. */
    private const ALL_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    public function testEveryOtherPageSendsAVisitorToLogin(): void
    {
        $client = static::createClient();
        // Un membre qui existe : avec un identifiant inconnu, une page pourrait répondre 404 sans être protégée.
        $id = $this->createMember('lea@example.com')->getId();
        $protected = $this->protectedRoutes();
        $this->assertArrayHasKey('app_profile', $protected);

        foreach ($protected as $name => $route) {
            $parameters = array_fill_keys($route->compile()->getPathVariables(), $id);
            foreach ($route->getMethods() ?: self::ALL_METHODS as $method) {
                $router = static::getContainer()->get(RouterInterface::class);
                $url = $router->generate($name, $parameters);
                // Si une autre route répondait à cette adresse, on testerait sa protection à elle.
                $router->getContext()->setMethod($method);
                $this->assertSame($name, $router->match($url)['_route'], sprintf('%s %s ne mène pas à la route %s : sa protection ne serait pas testée.', $method, $url, $name));

                $client->request($method, $url);

                $response = $client->getResponse();
                // L'adresse de redirection peut être complète ou réduite à son chemin.
                $target = $response->isRedirect() ? parse_url((string) $response->headers->get('Location'), \PHP_URL_PATH) : null;
                $this->assertSame('/connexion', $target, sprintf('%s %s (route %s) répond %d à un visiteur, au lieu de l\'envoyer à la connexion.', $method, $url, $name, $response->getStatusCode()));
            }
        }
    }

    public function testPublicListOnlyNamesExistingRoutes(): void
    {
        $routes = static::getContainer()->get(RouterInterface::class)->getRouteCollection();

        foreach (self::PUBLIC_ROUTES as $name) {
            $this->assertNotNull($routes->get($name), $name);
        }
    }

    /**
     * @return array<string, Route>
     */
    private function protectedRoutes(): array
    {
        return array_filter(
            static::getContainer()->get(RouterInterface::class)->getRouteCollection()->all(),
            static fn (string $name): bool => !\in_array($name, self::PUBLIC_ROUTES, true) && !preg_match(self::TOOL_ROUTES, $name),
            \ARRAY_FILTER_USE_KEY,
        );
    }
}
