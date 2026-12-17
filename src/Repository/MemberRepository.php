<?php

namespace App\Repository;

use App\Entity\Member;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<Member>
 */
class MemberRepository extends ServiceEntityRepository implements UserLoaderInterface, PasswordUpgraderInterface
{
    public const PER_PAGE = 20;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Member::class);
    }

    /**
     * Charge sans tenir compte des majuscules ni des espaces ordinaires au bord, comme l'entité enregistre l'adresse.
     */
    public function loadUserByIdentifier(string $identifier): ?Member
    {
        try {
            $email = Member::normalizeEmail($identifier);
        } catch (\InvalidArgumentException) {
            // Adresse que Member refuse d'enregistrer : personne ne la porte, et PostgreSQL ne saurait pas toujours la comparer.
            return null;
        }

        return $this->findOneBy(['email' => $email]);
    }

    /**
     * @return list<Member>
     */
    public function findPage(int $page): array
    {
        return $this->createQueryBuilder('m')
            ->orderBy('m.name', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->setFirstResult((max(1, $page) - 1) * self::PER_PAGE)
            ->setMaxResults(self::PER_PAGE)
            ->getQuery()
            ->getResult();
    }

    /**
     * Appelé par Symfony pour remplacer un hash devenu trop faible par un nouveau, à la connexion.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof Member) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->changePassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }
}
