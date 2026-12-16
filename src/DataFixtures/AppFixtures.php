<?php

namespace App\DataFixtures;

use App\Entity\Member;
use App\Security\Role;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

class AppFixtures extends Fixture
{
    /** Mot de passe commun, réservé au développement : il est publié dans le README. */
    public const PASSWORD = 'demo-symfony-2026';

    /** Les membres ordinaires, dans l'ordre d'inscription : aucun hasard, deux chargements donnent les mêmes données. */
    private const MEMBERS = [
        'Camille Durand', 'Hugo Lambert', 'Inès Moreau', 'Louis Fabre', 'Manon Girard', 'Nathan Roux',
        'Léa Martin', 'Sacha Petit', 'Chloé Bernard', 'Jules Robert', 'Emma Richard', 'Lucas Simon',
        'Zoé Michel', 'Arthur Leroy', 'Jade Garnier', 'Tom Faure', 'Alice Andre', 'Noah Mercier',
        'Lina Blanc', 'Paul Guerin', 'Eva Muller', 'Théo Henry',
    ];

    /** Rangs, dans MEMBERS, des comptes désactivés. */
    private const DISABLED = [5, 14];

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        private readonly SluggerInterface $slugger,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $registeredAt = new DatePoint('2026-01-05 09:00 UTC');

        $manager->persist($this->member('responsable@example.com', 'Responsable', $registeredAt, Role::Owner));
        $manager->persist($this->member('admin@example.com', 'Administrateur', $registeredAt, Role::Admin));
        $manager->persist($this->member('admin2@example.com', 'Administratrice', $registeredAt, Role::Admin));

        foreach (self::MEMBERS as $rank => $name) {
            $email = $this->slugger->slug($name)->lower().'@example.com';
            $member = $this->member($email, $name, $registeredAt->modify(sprintf('+%d days', $rank + 1)), Role::Member);
            if (\in_array($rank, self::DISABLED, true)) {
                $member->disable();
            }
            $manager->persist($member);
        }

        $manager->flush();
    }

    private function member(string $email, string $name, DatePoint $registeredAt, Role $role): Member
    {
        $member = new Member($email, $name, $registeredAt, $role);
        $member->changePassword($this->hasher->hashPassword($member, self::PASSWORD));

        return $member;
    }
}
