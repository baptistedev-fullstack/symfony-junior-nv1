<?php

namespace App\Tests;

use App\Entity\Member;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class KernelTest extends KernelTestCase
{
    use MemberTrait;

    private string $previousTimezone;

    protected function setUp(): void
    {
        $this->previousTimezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        date_default_timezone_set($this->previousTimezone);
    }

    public function testDatesAreReadInUtcWhateverThePhpTimezone(): void
    {
        // Un php.ini réglé ailleurs. Le fuseau est imposé ici : le test prouve la même chose sur toutes les machines.
        date_default_timezone_set('America/New_York');
        self::bootKernel();
        $id = $this->createMember()->getId();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        // Sans clear(), Doctrine rendrait l'objet déjà en mémoire, sans relire la base.
        $entityManager->clear();
        $member = $entityManager->find(Member::class, $id);

        $this->assertSame('2026-01-10T10:00:00+00:00', $member->getRegisteredAt()->format(\DATE_ATOM));
    }
}
