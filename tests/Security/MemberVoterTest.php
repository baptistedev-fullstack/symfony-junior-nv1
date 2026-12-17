<?php

namespace App\Tests\Security;

use App\Entity\Member;
use App\Security\Role;
use App\Security\Voter\MemberVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\RoleHierarchyVoter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchy;

/**
 * Les droits eux-mêmes sont vérifiés par AccessMatrixTest.
 */
class MemberVoterTest extends TestCase
{
    #[DataProvider('denials')]
    public function testDenialGivesAReason(?Role $actor, string $right, ?Member $target, string $reason): void
    {
        $vote = new Vote();

        $result = $this->voter()->vote($this->token($actor), $target, [$right], $vote);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
        $this->assertSame([$reason], $vote->reasons);
    }

    /**
     * @return iterable<string, array{?Role, string, ?Member, string}>
     */
    public static function denials(): iterable
    {
        $member = self::member('lea@example.com');
        $admin = self::member('admin@example.com', Role::Admin);
        $owner = self::member('responsable@example.com', Role::Owner);
        $disabled = self::member('hugo@example.com');
        $disabled->disable();

        yield 'visiteur' => [null, MemberVoter::VIEW, $member, 'Il faut être connecté.'];
        yield 'liste vue par un membre' => [Role::Member, MemberVoter::VIEW, null, 'Il faut être administrateur.'];
        yield 'fiche vue par un membre' => [Role::Member, MemberVoter::VIEW, $member, 'Il faut être administrateur.'];
        yield 'statut changé par un membre' => [Role::Member, MemberVoter::CHANGE_STATUS, $member, 'Il faut être administrateur.'];
        yield 'statut d\'un administrateur' => [Role::Admin, MemberVoter::CHANGE_STATUS, $admin, 'Seul un responsable agit sur un administrateur ou un responsable.'];
        yield 'statut d\'un responsable' => [Role::Admin, MemberVoter::CHANGE_STATUS, $owner, 'Seul un responsable agit sur un administrateur ou un responsable.'];
        yield 'son propre statut' => [Role::Owner, MemberVoter::CHANGE_STATUS, self::member('moi@example.com', Role::Owner), 'Personne ne change son propre statut.'];
        yield 'rôle changé par un administrateur' => [Role::Admin, MemberVoter::CHANGE_ROLE, $member, 'Il faut être responsable.'];
        yield 'son propre rôle' => [Role::Owner, MemberVoter::CHANGE_ROLE, self::member('moi@example.com', Role::Owner), 'Personne ne change son propre rôle.'];
        yield 'emprunt par un membre' => [Role::Member, MemberVoter::IMPERSONATE, $member, 'Il faut être administrateur.'];
        yield 'emprunt d\'un administrateur' => [Role::Owner, MemberVoter::IMPERSONATE, $admin, 'Seule l\'identité d\'un simple membre peut être empruntée.'];
        yield 'emprunt d\'un compte désactivé' => [Role::Owner, MemberVoter::IMPERSONATE, $disabled, 'Ce compte est désactivé.'];
    }

    #[DataProvider('ignoredVotes')]
    public function testOtherAttributesAreIgnored(string $right, mixed $subject): void
    {
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter()->vote($this->token(Role::Owner), $subject, [$right]));
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function ignoredVotes(): iterable
    {
        yield 'rôle de Symfony' => ['ROLE_ADMIN', self::member('lea@example.com')];
        yield 'droit inconnu' => ['MEMBER_DELETE', self::member('lea@example.com')];
        yield 'autre objet' => [MemberVoter::VIEW, new \stdClass()];
        // Sans membre, seul « voir » a un sens : la liste.
        yield 'statut sans membre' => [MemberVoter::CHANGE_STATUS, null];
        yield 'rôle sans membre' => [MemberVoter::CHANGE_ROLE, null];
        yield 'emprunt sans membre' => [MemberVoter::IMPERSONATE, null];
    }

    private function voter(): MemberVoter
    {
        // Les rôles suivent la hiérarchie, comme dans security.yaml.
        $hierarchy = new RoleHierarchy(['ROLE_ADMIN' => ['ROLE_USER'], 'ROLE_SUPER_ADMIN' => ['ROLE_ADMIN']]);

        return new MemberVoter(new AccessDecisionManager([new RoleHierarchyVoter($hierarchy)]));
    }

    private function token(?Role $role): TokenInterface
    {
        if (null === $role) {
            return new NullToken();
        }
        $actor = self::member('moi@example.com', $role);

        return new UsernamePasswordToken($actor, 'main', $actor->getRoles());
    }

    private static function member(string $email, Role $role = Role::Member): Member
    {
        return new Member($email, 'Nom', new DatePoint('2026-01-10 10:00 UTC'), $role);
    }
}
