<?php

namespace App\Tests\Security;

use App\Security\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

class RoleTest extends KernelTestCase
{
    #[DataProvider('labels')]
    public function testLabel(Role $role, string $value, string $label): void
    {
        $this->assertSame($value, $role->value);
        $this->assertSame($label, $role->label());
    }

    /**
     * @return iterable<string, array{Role, string, string}>
     */
    public static function labels(): iterable
    {
        yield 'membre' => [Role::Member, 'ROLE_USER', 'Membre'];
        yield 'administrateur' => [Role::Admin, 'ROLE_ADMIN', 'Administrateur'];
        yield 'responsable' => [Role::Owner, 'ROLE_SUPER_ADMIN', 'Responsable'];
    }

    public function testHierarchyGivesEachRoleTheOnesBelowIt(): void
    {
        $hierarchy = static::getContainer()->get(RoleHierarchyInterface::class);

        $this->assertEqualsCanonicalizing(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_USER'], $hierarchy->getReachableRoleNames(['ROLE_SUPER_ADMIN']));
        $this->assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_USER'], $hierarchy->getReachableRoleNames(['ROLE_ADMIN']));
        $this->assertSame(['ROLE_USER'], $hierarchy->getReachableRoleNames(['ROLE_USER']));
    }
}
