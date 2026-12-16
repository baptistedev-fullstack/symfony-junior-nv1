<?php

namespace App\Tests\Controller\Admin;

use App\Security\Role;
use App\Tests\MemberTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

class MemberAdminTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use MemberTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        static::mockTime();
        $this->client = static::createClient();
        $this->clearLoginAttempts();
        $this->createMember('responsable@example.com', Role::Owner);
        $this->createMember('admin@example.com', Role::Admin);
    }

    public function testListIsPaginated(): void
    {
        for ($number = 1; $number <= 23; ++$number) {
            $this->createMember(sprintf('membre%02d@example.com', $number));
        }
        $this->logIn($this->client, 'admin@example.com');

        $crawler = $this->client->request('GET', '/admin/membres');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', '25 membres');
        $first = $crawler->filter('tbody tr a')->extract(['href']);
        $this->assertCount(20, $first);
        $this->assertSame(['Page 1 sur 2', 'Page suivante'], $this->pagination());

        $crawler = $this->client->clickLink('Page suivante');
        $this->assertResponseIsSuccessful();
        $this->assertSame(['Page précédente', 'Page 2 sur 2'], $this->pagination());
        $second = $crawler->filter('tbody tr a')->extract(['href']);
        $this->assertCount(5, $second);
        $this->assertCount(25, array_unique([...$first, ...$second]));

        $this->client->clickLink('Page précédente');
        $this->assertSame('/admin/membres', $this->client->getRequest()->getRequestUri());
    }

    public function testListShowsTheRoleAndTheStatusAndLeadsToTheMember(): void
    {
        $hugo = $this->createMember('hugo@example.com', enabled: false);
        $this->logIn($this->client, 'admin@example.com');
        $this->client->followRedirect();

        $this->client->clickLink('Membres');
        $rows = $this->client->getCrawler()->filter('tbody tr')->each(static fn ($row) => $row->filter('td, th')->each(static fn ($cell) => $cell->text()));
        $this->assertSame([
            ['Admin', 'admin@example.com', 'Administrateur', 'Actif'],
            ['Hugo', 'hugo@example.com', 'Membre', 'Désactivé'],
            ['Responsable', 'responsable@example.com', 'Responsable', 'Actif'],
        ], $rows);
        $this->assertSelectorNotExists('.pagination');

        $this->client->clickLink('Hugo');
        $this->assertResponseIsSuccessful();
        $this->assertSame('/admin/membres/'.$hugo->getId(), $this->client->getRequest()->getPathInfo());
        $this->assertSelectorTextSame('h1', 'Hugo');
    }

    #[DataProvider('impossiblePages')]
    public function testImpossiblePageIsNotFound(string $page): void
    {
        $this->logIn($this->client, 'admin@example.com');

        $this->client->request('GET', '/admin/membres?page='.$page);

        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function impossiblePages(): iterable
    {
        yield 'zéro' => ['0'];
        yield 'négative' => ['-1'];
        yield 'après la dernière' => ['2'];
        yield 'texte' => ['abc'];
        yield 'plus grand entier de PHP' => [(string) \PHP_INT_MAX];
        yield 'plus grande que tout entier' => ['99999999999999999999'];
        yield 'octet illisible' => ['%E9'];
    }

    #[DataProvider('impossibleIds')]
    public function testImpossibleMemberIsNotFound(string $id): void
    {
        $this->logIn($this->client, 'responsable@example.com');

        $this->client->request('GET', '/admin/membres/'.$id);
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/membres/'.$id.'/role');
        $this->assertResponseStatusCodeSame(404);
        $this->forgePost($this->client, '/admin/membres/'.$id.'/statut', ['status' => 'disabled']);
        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function impossibleIds(): iterable
    {
        yield 'inconnu' => ['999999999'];
        yield 'zéro' => ['0'];
        yield 'négatif' => ['-1'];
        yield 'texte' => ['abc'];
        yield 'décimal' => ['1.5'];
        yield 'trop grand pour PostgreSQL' => ['2147483648'];
        yield 'trop grand pour PHP' => ['99999999999999999999'];
    }

    /**
     * La seconde barrière, « access_control », répond avant de chercher le membre : elle ne révèle pas quels numéros existent.
     */
    public function testUnknownMemberIsNotRevealedToOthers(): void
    {
        $this->client->request('GET', '/admin/membres/999999999');
        $this->assertResponseRedirects('/connexion');

        $this->createMember('lea@example.com');
        $this->logIn($this->client);
        $this->client->request('GET', '/admin/membres/999999999');
        $this->assertResponseStatusCodeSame(403);

        // L'emprunt fait exception à cette barrière : un simple membre atteint la route, où il manque ici un membre à emprunter.
        $this->forgePost($this->client, '/admin/emprunt');
        $this->assertResponseStatusCodeSame(400);
    }

    public function testStatusIsSetNotToggled(): void
    {
        $lea = $this->createMember('lea@example.com');
        $this->logIn($this->client, 'admin@example.com');
        $form = $this->client->request('GET', '/admin/membres/'.$lea->getId())->selectButton('Désactiver le compte')->form();

        // Un double clic, ou la même page ouverte dans deux onglets.
        foreach (['premier', 'second'] as $attempt) {
            $this->client->submit($form);
            $this->assertResponseRedirects('/admin/membres/'.$lea->getId(), 303, $attempt);
            $this->assertFalse($this->findMember('lea@example.com')->isEnabled(), $attempt);
        }
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.flash-success', 'Le compte est désactivé.');

        $this->client->submitForm('Réactiver le compte');
        $this->assertTrue($this->findMember('lea@example.com')->isEnabled());
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.flash-success', 'Le compte est actif.');
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('unreadableStatuses')]
    public function testUnreadableStatusChangesNothing(array $fields): void
    {
        $lea = $this->createMember('lea@example.com');
        $hugo = $this->createMember('hugo@example.com', enabled: false);
        $this->logIn($this->client, 'admin@example.com');

        foreach ([$lea, $hugo] as $member) {
            $this->forgePost($this->client, '/admin/membres/'.$member->getId().'/statut', $fields);
            $this->assertResponseStatusCodeSame(400);
        }
        $this->assertTrue($this->findMember('lea@example.com')->isEnabled());
        $this->assertFalse($this->findMember('hugo@example.com')->isEnabled());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unreadableStatuses(): iterable
    {
        yield 'absent' => [[]];
        yield 'vide' => [['status' => '']];
        yield 'inconnu' => [['status' => 'supprimé']];
        yield 'tableau' => [['status' => ['disabled']]];
        yield 'illisible' => [['status' => "\xE9"]];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('unreadableRoles')]
    public function testUnreadableRoleChangesNothing(array $fields): void
    {
        $lea = $this->createMember('lea@example.com');
        $this->logIn($this->client, 'responsable@example.com');

        $this->forgePost($this->client, '/admin/membres/'.$lea->getId().'/role', $fields);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.form-errors', 'Choisissez un rôle de la liste.');
        $this->assertSame(Role::Member, $this->findMember('lea@example.com')->getRole());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unreadableRoles(): iterable
    {
        yield 'absent' => [['role' => ['_token' => 'csrf-token']]];
        yield 'vide' => [['role' => ['_token' => 'csrf-token', 'role' => '']]];
        yield 'inconnu' => [['role' => ['_token' => 'csrf-token', 'role' => 'ROLE_ALLOWED_TO_SWITCH']]];
        yield 'tableau' => [['role' => ['_token' => 'csrf-token', 'role' => ['ROLE_ADMIN']]]];
        yield 'illisible' => [['role' => ['_token' => 'csrf-token', 'role' => "\xE9"]]];
    }

    public function testEmptyRoleRequestIsRefused(): void
    {
        $lea = $this->createMember('lea@example.com');
        $this->logIn($this->client, 'responsable@example.com');

        $this->forgePost($this->client, '/admin/membres/'.$lea->getId().'/role');

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(Role::Member, $this->findMember('lea@example.com')->getRole());
    }

    public function testOwnerChangesARole(): void
    {
        $lea = $this->createMember('lea@example.com');
        $this->logIn($this->client, 'responsable@example.com');
        $this->client->request('GET', '/admin/membres/'.$lea->getId());

        $this->client->clickLink('Changer le rôle');
        $this->assertSelectorTextSame('h1', 'Changer le rôle de Lea');
        $this->assertSelectorExists('select option[selected][value="ROLE_USER"]');
        $this->assertSelectorTextContains('main', 'Le nouveau rôle s\'applique dès la prochaine page ouverte. Une session en cours sera fermée.');
        $this->client->submitForm('Changer le rôle', ['role[role]' => 'ROLE_ADMIN']);

        $this->assertResponseRedirects('/admin/membres/'.$lea->getId(), 303);
        $this->client->followRedirect();
        $this->assertSelectorTextSame('.flash-success', 'Rôle modifié : Administrateur.');
        $this->assertSame(Role::Admin, $this->findMember('lea@example.com')->getRole());

        // Le même rôle : rien à faire, rien à annoncer.
        $this->client->clickLink('Changer le rôle');
        $this->client->submitForm('Changer le rôle');
        $this->client->followRedirect();
        $this->assertSelectorNotExists('.flash');
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('buttons')]
    public function testButtonsMatchTheRights(string $actor, string $target, array $expected): void
    {
        $this->createMember('lea@example.com');
        $this->createMember('hugo@example.com', enabled: false);
        $this->createMember('admin2@example.com', Role::Admin);
        $this->createMember('responsable2@example.com', Role::Owner);
        $this->logIn($this->client, $actor);

        $crawler = $this->client->request('GET', '/admin/membres/'.$this->findMember($target)->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSame($expected, $crawler->filter('.actions a, .actions button')->each(static fn ($button) => $button->text()));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function buttons(): iterable
    {
        $admin = 'admin@example.com';
        $owner = 'responsable@example.com';
        yield 'administrateur, membre' => [$admin, 'lea@example.com', ['Désactiver le compte', 'Voir le site en tant que Lea']];
        yield 'administrateur, membre désactivé' => [$admin, 'hugo@example.com', ['Réactiver le compte']];
        yield 'administrateur, autre administrateur' => [$admin, 'admin2@example.com', []];
        yield 'administrateur, responsable' => [$admin, $owner, []];
        yield 'administrateur, lui-même' => [$admin, $admin, []];
        yield 'responsable, membre' => [$owner, 'lea@example.com', ['Désactiver le compte', 'Changer le rôle', 'Voir le site en tant que Lea']];
        yield 'responsable, membre désactivé' => [$owner, 'hugo@example.com', ['Réactiver le compte', 'Changer le rôle']];
        yield 'responsable, administrateur' => [$owner, $admin, ['Désactiver le compte', 'Changer le rôle']];
        yield 'responsable, autre responsable' => [$owner, 'responsable2@example.com', ['Désactiver le compte', 'Changer le rôle']];
        yield 'responsable, lui-même' => [$owner, $owner, []];
    }

    public function testMemberDoesNotSeeTheAdministrationLink(): void
    {
        $this->createMember('lea@example.com');
        $this->logIn($this->client);

        $this->client->request('GET', '/profil');

        $this->assertSelectorNotExists('a[href^="/admin"]');
    }

    public function testRoleChangeNeedsARecentPassword(): void
    {
        $url = '/admin/membres/'.$this->createMember('lea@example.com')->getId().'/role';
        $this->logIn($this->client, 'responsable@example.com');
        $form = $this->client->request('GET', $url)->selectButton('Changer le rôle')->form(['role[role]' => 'ROLE_ADMIN']);

        static::mockTime('+301 seconds');
        $this->client->submit($form);
        $this->assertResponseRedirects('/connexion');
        $this->assertSame(Role::Member, $this->findMember('lea@example.com')->getRole());

        $this->client->request('GET', $url);
        $this->assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        $this->client->submitForm('Confirmer', ['_password' => 'un mot de passe solide']);
        $this->assertResponseRedirects('http://localhost'.$url);
        $this->client->followRedirect();
        $this->client->submitForm('Changer le rôle', ['role[role]' => 'ROLE_ADMIN']);
        $this->assertSame(Role::Admin, $this->findMember('lea@example.com')->getRole());
    }

    /**
     * Demander le mot de passe avant de refuser ferait croire que l'action est permise.
     */
    public function testSomeoneWithoutTheRightIsRefusedRatherThanAskedForAPassword(): void
    {
        $url = '/admin/membres/'.$this->createMember('lea@example.com')->getId().'/role';
        $this->logIn($this->client, 'admin@example.com');
        static::mockTime('+301 seconds');

        $this->client->request('GET', $url);
        $this->assertResponseStatusCodeSame(403);
        $this->forgePost($this->client, $url, ['role' => ['role' => 'ROLE_ADMIN', '_token' => 'csrf-token']]);
        $this->assertResponseStatusCodeSame(403);
    }

    #[DataProvider('forgedForms')]
    public function testBadTokenChangesNothing(string $action): void
    {
        $lea = $this->createMember('lea@example.com');
        $this->logIn($this->client, 'responsable@example.com');
        $url = '/admin/membres/'.$lea->getId().'/'.$action;

        foreach (['faux', null, 'csrf-token'] as $token) {
            // Le dernier jeton est le bon, mais envoyé par un autre site.
            $site = 'csrf-token' === $token ? 'https://autre.example.com' : 'http://localhost';
            $this->client->request('POST', $url, 'statut' === $action
                ? ['status' => 'disabled', '_csrf_token' => $token]
                : ['role' => ['role' => 'ROLE_ADMIN', '_token' => $token]],
                server: ['HTTP_ORIGIN' => $site, 'HTTP_REFERER' => $site.'/'],
            );
            $this->assertResponseStatusCodeSame('statut' === $action ? 403 : 422);
        }

        $member = $this->findMember('lea@example.com');
        $this->assertTrue($member->isEnabled());
        $this->assertSame(Role::Member, $member->getRole());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forgedForms(): iterable
    {
        yield 'statut' => ['statut'];
        yield 'rôle' => ['role'];
    }

    public function testDisabledMemberIsOutAtTheNextRequest(): void
    {
        $lea = $this->createMember('lea@example.com');
        $member = $this->secondBrowser('lea@example.com');

        $this->logIn($this->client, 'admin@example.com');
        $this->client->request('GET', '/admin/membres/'.$lea->getId());
        $this->client->submitForm('Désactiver le compte');

        $member->request('GET', '/profil');
        $this->assertIsSentToLogin($member);
    }

    public function testNewRoleAppliesAtTheNextRequest(): void
    {
        $admin2 = $this->createMember('admin2@example.com', Role::Admin);
        $demoted = $this->secondBrowser('admin2@example.com');
        $demoted->request('GET', '/admin/membres');
        $this->assertSame(200, $demoted->getResponse()->getStatusCode());

        $this->logIn($this->client, 'responsable@example.com');
        $this->client->request('GET', '/admin/membres/'.$admin2->getId().'/role');
        $this->client->submitForm('Changer le rôle', ['role[role]' => 'ROLE_USER']);

        // Symfony ferme la session dont le rôle a changé ; à la connexion suivante, le nouveau rôle s'applique.
        $demoted->request('GET', '/admin/membres');
        $this->assertIsSentToLogin($demoted);
        $this->logIn($demoted, 'admin2@example.com');
        $demoted->request('GET', '/admin/membres');
        $this->assertSame(403, $demoted->getResponse()->getStatusCode());
    }

    /**
     * @return list<string>
     */
    private function pagination(): array
    {
        return $this->client->getCrawler()->filter('.pagination > *')->each(static fn ($element) => $element->text());
    }

    private function assertIsSentToLogin(KernelBrowser $browser): void
    {
        $this->assertSame(302, $browser->getResponse()->getStatusCode());
        $this->assertSame('/connexion', parse_url((string) $browser->getResponse()->headers->get('Location'), \PHP_URL_PATH));
    }

    private function secondBrowser(string $email): KernelBrowser
    {
        $browser = new KernelBrowser($this->client->getKernel());
        $this->logIn($browser, $email);
        $browser->request('GET', '/profil');
        $this->assertSame(200, $browser->getResponse()->getStatusCode());

        return $browser;
    }
}
