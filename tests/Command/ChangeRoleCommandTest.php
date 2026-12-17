<?php

namespace App\Tests\Command;

use App\Entity\Member;
use App\Security\Role;
use App\Tests\MemberTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

class ChangeRoleCommandTest extends KernelTestCase
{
    use MemberTrait;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->tester = new CommandTester((new Application($kernel))->find('app:member:role'));
    }

    #[DataProvider('roles')]
    public function testChangesTheRole(string $argument, Role $expected): void
    {
        $id = $this->createMember('lea@example.com')->getId();

        $exitCode = $this->tester->execute(['email' => 'LEA@example.com', 'role' => $argument]);

        $this->assertSame(0, $exitCode);
        $this->assertSame($expected, $this->reload($id)->getRole());
    }

    /**
     * @return iterable<string, array{string, Role}>
     */
    public static function roles(): iterable
    {
        yield 'responsable' => ['responsable', Role::Owner];
        yield 'administrateur' => ['administrateur', Role::Admin];
        yield 'membre' => ['membre', Role::Member];
        yield 'majuscules et espaces' => ['  Administrateur ', Role::Admin];
    }

    public function testKeepsADisabledMemberDisabled(): void
    {
        $id = $this->createMember('lea@example.com', Role::Member, enabled: false)->getId();

        $exitCode = $this->tester->execute(['email' => 'lea@example.com', 'role' => 'administrateur']);

        $member = $this->reload($id);
        $this->assertSame(0, $exitCode);
        $this->assertSame(Role::Admin, $member->getRole());
        $this->assertFalse($member->isEnabled());
    }

    /**
     * @param array{email: string, role: string} $arguments
     */
    #[DataProvider('invalidArguments')]
    public function testUnknownEmailOrRoleFails(array $arguments, string $message): void
    {
        $id = $this->createMember('lea@example.com', Role::Admin)->getId();

        $exitCode = $this->tester->execute($arguments);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString($message, preg_replace('/\s+/', ' ', $this->tester->getDisplay()));
        $this->assertSame(Role::Admin, $this->reload($id)->getRole());
    }

    /**
     * @return iterable<string, array{array{email: string, role: string}, string}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'email inconnu' => [['email' => 'personne@example.com', 'role' => 'membre'], 'Aucun membre n\'a l\'adresse personne@example.com.'];
        yield 'rôle avec balise' => [['email' => 'lea@example.com', 'role' => '<error>'], 'Rôle inconnu : « <error> ».'];
        yield 'email avec balise' => [['email' => '<error>@example.com', 'role' => 'membre'], 'Aucun membre n\'a l\'adresse <error>@example.com.'];
        yield 'email illisible' => [['email' => "a\xE9", 'role' => 'membre'], 'Aucun membre n\'a l\'adresse a'];
        yield 'rôle inconnu' => [['email' => 'lea@example.com', 'role' => 'chef'], 'Rôle inconnu : « chef ». Choisissez membre, administrateur ou responsable.'];
    }

    private function reload(?int $id): Member
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(Member::class, $id);
    }
}
