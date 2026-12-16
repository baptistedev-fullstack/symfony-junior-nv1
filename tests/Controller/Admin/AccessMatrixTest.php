<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Member;
use App\Security\Role;
use App\Security\Voter\MemberVoter;
use App\Tests\MemberTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Qui a le droit de faire quoi : le tableau de la documentation, vérifié case par case.
 */
class AccessMatrixTest extends WebTestCase
{
    use MemberTrait;

    public const ACTORS = ['Visiteur', 'Membre', 'Administrateur', 'Responsable'];

    /** Les mêmes lignes et les mêmes mots que dans la documentation. */
    public const TABLE = [
        'Voir son profil' => ['connexion', 'oui', 'oui', 'oui'],
        'Voir la liste ou la fiche d\'un membre' => ['connexion', 'non', 'oui', 'oui'],
        'Désactiver ou réactiver un membre' => ['connexion', 'non', 'oui', 'oui'],
        'Désactiver ou réactiver un administrateur ou un responsable' => ['connexion', 'non', 'non', 'oui'],
        'Changer le rôle d\'un autre' => ['connexion', 'non', 'non', 'oui'],
        'Emprunter l\'identité d\'un membre actif' => ['connexion', 'non', 'oui', 'oui'],
        'Emprunter celle d\'un administrateur, d\'un responsable ou d\'un compte désactivé' => ['connexion', 'non', 'non', 'non'],
        'Changer son propre statut ou son propre rôle' => ['connexion', 'non', 'non', 'non'],
    ];

    private KernelBrowser $client;

    #[DataProvider('cells')]
    public function testAccess(?Role $actor, string $action, int $status): void
    {
        $this->client = static::createClient();
        $this->clearLoginAttempts();
        $self = null === $actor ? null : $this->createMember('moi@example.com', $actor);
        // Les membres visés existent tous avant le premier essai.
        $attempts = $this->attempts($action, $self);
        $this->assertNotEmpty($attempts);
        if (null !== $self) {
            $this->logIn($this->client, 'moi@example.com');
        }

        foreach ($attempts as $label => $attempt) {
            $before = $this->membersInDatabase();

            if ('GET' === $attempt['method']) {
                $this->client->request('GET', $attempt['url']);
            } else {
                $this->forgePost($this->client, $attempt['url'], $attempt['fields'] ?? []);
            }

            $this->assertSame($status, $this->client->getResponse()->getStatusCode(), $label);
            if (null === $actor) {
                $location = (string) $this->client->getResponse()->headers->get('Location');
                $this->assertSame('/connexion', parse_url($location, \PHP_URL_PATH), $label);
            }
            $granted = null !== $actor && 403 !== $status;
            $this->assertEffect($attempt, $granted, $before, $label);
            $this->assertVoterAgrees($attempt, $self, $granted, $label);
        }
    }

    /**
     * @return iterable<string, array{?Role, string, int}>
     */
    public static function cells(): iterable
    {
        $roles = [null, Role::Member, Role::Admin, Role::Owner];

        foreach (self::TABLE as $action => $answers) {
            foreach ($answers as $column => $answer) {
                yield self::ACTORS[$column].' : '.$action => [$roles[$column], $action, match ($answer) {
                    'connexion' => 302,
                    'non' => 403,
                    'oui' => match (true) {
                        str_starts_with($action, 'Voir') => 200,
                        // Le pare-feu redirige en 302, nos contrôleurs en 303.
                        str_starts_with($action, 'Emprunter') => 302,
                        default => 303,
                    },
                }];
            }
        }
    }

    public function testEveryRoleAndActionIsCovered(): void
    {
        $cells = iterator_to_array(self::cells(), false);
        $pairs = array_map(static fn (array $cell): string => ($cell[0]->value ?? 'visiteur').' '.$cell[1], $cells);

        $this->assertCount(4 * 8, $pairs);
        $this->assertSame($pairs, array_values(array_unique($pairs)));
        foreach ([null, ...Role::cases()] as $actor) {
            $this->assertCount(8, array_filter($cells, static fn (array $cell): bool => $cell[0] === $actor));
        }
    }

    /**
     * Les requêtes qui essaient une action : toutes doivent recevoir la même réponse.
     * « changes » est l'effet attendu en base, « shows » un texte de la page, « becomes » l'identité empruntée.
     *
     * @return array<string, array{method: string, url: string, fields?: array<string, mixed>, right: ?string, target: ?Member, changes?: array<string, array{Role, bool}>, shows?: string, becomes?: string}>
     */
    private function attempts(string $action, ?Member $self): array
    {
        $lea = $this->createMember('lea@example.com');
        $own = $self ?? $lea;

        return match ($action) {
            'Voir son profil' => [
                'profil' => ['method' => 'GET', 'url' => '/profil', 'right' => null, 'target' => null, 'shows' => $own->getEmail()],
            ],
            'Voir la liste ou la fiche d\'un membre' => [
                'liste' => ['method' => 'GET', 'url' => '/admin/membres', 'right' => MemberVoter::VIEW, 'target' => null, 'shows' => 'lea@example.com'],
                'fiche' => ['method' => 'GET', 'url' => '/admin/membres/'.$lea->getId(), 'right' => MemberVoter::VIEW, 'target' => $lea, 'shows' => 'lea@example.com'],
            ],
            'Désactiver ou réactiver un membre' => [
                'désactiver un membre' => $this->statusAttempt($lea, false),
                'réactiver un membre' => $this->statusAttempt($this->createMember('hugo@example.com', enabled: false), true),
            ],
            'Désactiver ou réactiver un administrateur ou un responsable' => [
                'désactiver un administrateur' => $this->statusAttempt($this->createMember('admin1@example.com', Role::Admin), false),
                'réactiver un administrateur' => $this->statusAttempt($this->createMember('admin2@example.com', Role::Admin, enabled: false), true),
                'désactiver un responsable' => $this->statusAttempt($this->createMember('responsable1@example.com', Role::Owner), false),
                'réactiver un responsable' => $this->statusAttempt($this->createMember('responsable2@example.com', Role::Owner, enabled: false), true),
            ],
            'Changer le rôle d\'un autre' => [
                'nommer un administrateur' => $this->roleAttempt($lea, Role::Admin),
                'nommer un responsable' => $this->roleAttempt($this->createMember('admin1@example.com', Role::Admin), Role::Owner),
                'rétrograder un administrateur' => $this->roleAttempt($this->createMember('admin2@example.com', Role::Admin), Role::Member),
                'rétrograder un responsable' => $this->roleAttempt($this->createMember('responsable1@example.com', Role::Owner), Role::Member),
            ],
            'Emprunter l\'identité d\'un membre actif' => [
                'membre actif' => $this->impersonationAttempt($lea),
            ],
            'Emprunter celle d\'un administrateur, d\'un responsable ou d\'un compte désactivé' => [
                'administrateur' => $this->impersonationAttempt($this->createMember('admin1@example.com', Role::Admin)),
                'responsable' => $this->impersonationAttempt($this->createMember('responsable1@example.com', Role::Owner)),
                'compte désactivé' => $this->impersonationAttempt($this->createMember('hugo@example.com', enabled: false)),
            ],
            'Changer son propre statut ou son propre rôle' => [
                'se désactiver' => $this->statusAttempt($own, false),
                'changer son rôle' => $this->roleAttempt($own, Role::Admin === $own->getRole() ? Role::Member : Role::Admin),
            ],
            default => throw new \LogicException('Action inconnue : '.$action),
        };
    }

    /**
     * @return array{method: string, url: string, fields: array<string, mixed>, right: string, target: Member, changes: array<string, array{Role, bool}>}
     */
    private function statusAttempt(Member $target, bool $enabled): array
    {
        return [
            'method' => 'POST',
            'url' => '/admin/membres/'.$target->getId().'/statut',
            'fields' => ['status' => $enabled ? 'enabled' : 'disabled'],
            'right' => MemberVoter::CHANGE_STATUS,
            'target' => $target,
            'changes' => [$target->getEmail() => [$target->getRole(), $enabled]],
        ];
    }

    /**
     * @return array{method: string, url: string, fields: array<string, mixed>, right: string, target: Member, changes: array<string, array{Role, bool}>}
     */
    private function roleAttempt(Member $target, Role $role): array
    {
        return [
            'method' => 'POST',
            'url' => '/admin/membres/'.$target->getId().'/role',
            'fields' => ['role' => ['role' => $role->value, '_token' => 'csrf-token']],
            'right' => MemberVoter::CHANGE_ROLE,
            'target' => $target,
            'changes' => [$target->getEmail() => [$role, $target->isEnabled()]],
        ];
    }

    /**
     * @return array{method: string, url: string, fields: array<string, mixed>, right: string, target: Member, becomes: string}
     */
    private function impersonationAttempt(Member $target): array
    {
        return [
            'method' => 'POST',
            'url' => '/admin/emprunt',
            'fields' => ['_switch_user' => $target->getEmail()],
            'right' => MemberVoter::IMPERSONATE,
            'target' => $target,
            'becomes' => $target->getEmail(),
        ];
    }

    /**
     * @param array{method: string, url: string, changes?: array<string, array{Role, bool}>, shows?: string, becomes?: string, ...} $attempt
     * @param array<string, array{Role, bool}>                                                                                      $before
     */
    private function assertEffect(array $attempt, bool $granted, array $before, string $label): void
    {
        if (isset($attempt['changes'])) {
            $this->assertNotEquals($before, array_replace($before, $attempt['changes']), $label.' : cet essai ne changerait rien, il ne prouve rien.');
        }
        // Le membre visé, et lui seul.
        $this->assertEquals($granted ? array_replace($before, $attempt['changes'] ?? []) : $before, $this->membersInDatabase(), $label);

        if (isset($attempt['shows'])) {
            $this->assertSame($granted, str_contains((string) $this->client->getResponse()->getContent(), $attempt['shows']), $label);
        }

        if (isset($attempt['becomes'])) {
            $this->client->request('GET', '/profil');
            $shown = $this->client->getResponse()->isSuccessful() ? $this->client->getCrawler()->filter('main dl')->text() : '';
            $this->assertSame($granted, str_contains($shown, $attempt['becomes']), $label);
        }
    }

    /**
     * Interroge aussi le voter seul : « access_control » refuse l'administration aux membres avant lui, et cacherait une erreur.
     *
     * @param array{right: ?string, target: ?Member, ...} $attempt
     */
    private function assertVoterAgrees(array $attempt, ?Member $self, bool $granted, string $label): void
    {
        if (null === $attempt['right']) {
            return;
        }

        $token = null === $self ? new NullToken() : new UsernamePasswordToken($self, 'main', $self->getRoles());
        $decision = static::getContainer()->get(AccessDecisionManagerInterface::class)->decide($token, [$attempt['right']], $attempt['target']);

        $this->assertSame($granted, $decision, $label.' : le voter seul');
    }

    /**
     * @return array<string, array{Role, bool}>
     */
    private function membersInDatabase(): array
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $members = [];
        foreach ($entityManager->getRepository(Member::class)->findBy([], ['id' => 'ASC']) as $member) {
            $members[$member->getEmail()] = [$member->getRole(), $member->isEnabled()];
        }

        return $members;
    }
}
