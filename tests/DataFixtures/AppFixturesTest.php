<?php

namespace App\Tests\DataFixtures;

use App\DataFixtures\AppFixtures;
use App\Entity\Member;
use App\Security\Role;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixturesTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        static::getContainer()->get(AppFixtures::class)->load($this->entityManager);
        $this->entityManager->clear();
    }

    public function testFixturesLoad(): void
    {
        $members = $this->entityManager->getRepository(Member::class)->findAll();

        $this->assertCount(25, $members);
        $this->assertCount(1, $this->withRole($members, Role::Owner));
        $this->assertCount(2, $this->withRole($members, Role::Admin));
        $this->assertCount(2, array_filter($members, static fn (Member $member) => !$member->isEnabled()));
    }

    public function testNamedAccountsExistAndAreEnabled(): void
    {
        $repository = $this->entityManager->getRepository(Member::class);

        $this->assertSame(Role::Owner, $repository->findOneBy(['email' => 'responsable@example.com'])?->getRole());
        foreach (['admin@example.com', 'admin2@example.com'] as $email) {
            $admin = $repository->findOneBy(['email' => $email]);
            $this->assertSame(Role::Admin, $admin?->getRole());
            $this->assertTrue($admin->isEnabled());
        }
    }

    public function testEveryMemberHasTheDemonstrationPassword(): void
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        foreach ($this->entityManager->getRepository(Member::class)->findAll() as $member) {
            $this->assertTrue($hasher->isPasswordValid($member, 'demo-symfony-2026'), $member->getEmail());
        }
    }

    public function testOnlyExampleAddressesAreUsed(): void
    {
        foreach ($this->entityManager->getRepository(Member::class)->findAll() as $member) {
            $this->assertStringEndsWith('@example.com', $member->getEmail());
        }
    }

    /**
     * @param list<Member> $members
     *
     * @return list<Member>
     */
    private function withRole(array $members, Role $role): array
    {
        return array_values(array_filter($members, static fn (Member $member) => $role === $member->getRole()));
    }
}
