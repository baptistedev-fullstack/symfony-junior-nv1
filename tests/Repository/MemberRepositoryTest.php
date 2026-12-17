<?php

namespace App\Tests\Repository;

use App\Entity\Member;
use App\Repository\MemberRepository;
use App\Tests\InvisibleSpaces;
use App\Tests\MemberTrait;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;

class MemberRepositoryTest extends KernelTestCase
{
    use MemberTrait;

    private MemberRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = static::getContainer()->get(MemberRepository::class);
    }

    #[DataProvider('equivalentIdentifiers')]
    public function testLoadsByEmailWhateverTheCase(string $identifier): void
    {
        $member = $this->createMember('lea@example.com');

        $this->assertSame($member, $this->repository->loadUserByIdentifier($identifier));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function equivalentIdentifiers(): iterable
    {
        yield 'tel quel' => ['lea@example.com'];
        yield 'majuscules' => ['LEA@example.com'];
        yield 'espaces' => [' lea@example.com '];
        yield 'tabulation et retour à la ligne' => ["\tlea@example.com\r\n"];
    }

    #[DataProviderExternal(InvisibleSpaces::class, 'all')]
    public function testInvisibleSpaceMakesAnUnknownIdentifier(string $space): void
    {
        $this->createMember('lea@example.com');

        $this->assertNull($this->repository->loadUserByIdentifier($space.'lea@example.com'));
        $this->assertNull($this->repository->loadUserByIdentifier('lea@example.com'.$space));
    }

    #[DataProvider('unreadableIdentifiers')]
    public function testUnreadableIdentifierFindsNobody(string $identifier): void
    {
        $this->createMember('lea@example.com');

        $this->assertNull($this->repository->loadUserByIdentifier($identifier));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableIdentifiers(): iterable
    {
        yield 'UTF-8 invalide' => ["\xE9"];
        yield 'octet nul' => ["a\0b"];
        yield 'vide' => [''];
    }

    public function testEmailIsUniqueInTheDatabase(): void
    {
        $this->createMember('lea@example.com');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createMember('lea@example.com');
    }

    public function testUpgradePasswordSavesTheNewHash(): void
    {
        $id = $this->createMember()->getId();

        $this->repository->upgradePassword($this->repository->find($id), 'nouveau-hash');

        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->assertSame('nouveau-hash', $this->repository->find($id)->getPassword());
    }

    public function testFindPageSortsByNameThenId(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        // Insérés dans le désordre : l'ordre rendu ne peut venir que du tri.
        foreach (range(25, 1) as $number) {
            $entityManager->persist($this->numberedMember($number));
        }
        // Même nom que « Membre 03 », inscrit après lui.
        $entityManager->persist(new Member('doublon@example.com', 'Membre 03', new DatePoint('2026-01-10 10:00 UTC')));
        $entityManager->flush();

        $first = $this->repository->findPage(1);
        $second = $this->repository->findPage(2);

        $this->assertCount(20, $first);
        $this->assertCount(6, $second);
        $this->assertSame('membre03@example.com', $first[2]->getEmail());
        $this->assertSame('doublon@example.com', $first[3]->getEmail());
        $this->assertSame('Membre 25', $second[5]->getName());
        $this->assertSame([], $this->repository->findPage(3));
    }

    public function testIdBreaksTiesWhateverThePhysicalOrderOfTheRows(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $date = new DatePoint('2026-01-10 10:00 UTC');
        $older = new Member('premier@example.com', 'Même nom', $date);
        $newer = new Member('second@example.com', 'Même nom', $date);
        $entityManager->persist($older);
        $entityManager->persist($newer);
        $entityManager->flush();
        // PostgreSQL réécrit une ligne modifiée à la fin de la table : sans tri sur l'id, « second » passerait devant.
        $older->changeEmail('premier-modifie@example.com');
        $entityManager->flush();
        $entityManager->clear();

        $emails = array_map(static fn (Member $member) => $member->getEmail(), $this->repository->findPage(1));

        $this->assertSame(['premier-modifie@example.com', 'second@example.com'], $emails);
    }

    public function testPageBelowOneIsTheFirstPage(): void
    {
        $this->createMember();

        $this->assertCount(1, $this->repository->findPage(0));
    }

    private function numberedMember(int $number): Member
    {
        $label = sprintf('%02d', $number);

        return new Member(sprintf('membre%s@example.com', $label), 'Membre '.$label, new DatePoint('2026-01-10 10:00 UTC'));
    }
}
