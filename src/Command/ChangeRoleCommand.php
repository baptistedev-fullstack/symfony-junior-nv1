<?php

namespace App\Command;

use App\Entity\Member;
use App\Repository\MemberRepository;
use App\Security\Role;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

// Aucune page n'accorde le premier rôle de responsable : cette commande est le seul moyen d'en créer un.
#[AsCommand(
    name: 'app:member:role',
    description: 'Change le rôle d\'un membre : membre, administrateur ou responsable',
)]
class ChangeRoleCommand
{
    private const ROLES = [
        'membre' => Role::Member,
        'administrateur' => Role::Admin,
        'responsable' => Role::Owner,
    ];

    public function __construct(
        private readonly MemberRepository $members,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Adresse email du membre')] string $email,
        #[Argument('Nouveau rôle : membre, administrateur ou responsable')] string $role,
    ): int {
        // SymfonyStyle::error() protège déjà les balises « <...> » saisies par la personne.
        $newRole = self::ROLES[mb_strtolower(mb_trim($role))] ?? null;
        if (null === $newRole) {
            $io->error(sprintf('Rôle inconnu : « %s ». Choisissez membre, administrateur ou responsable.', mb_scrub($role)));

            return Command::FAILURE;
        }

        $member = $this->members->loadUserByIdentifier($email);
        if (!$member instanceof Member) {
            $io->error(sprintf('Aucun membre n\'a l\'adresse %s.', mb_scrub(mb_trim($email))));

            return Command::FAILURE;
        }

        $member->changeRole($newRole);
        $this->entityManager->flush();
        $io->success(sprintf('%s a maintenant le rôle « %s ».', $member->getEmail(), $newRole->label()));

        return Command::SUCCESS;
    }
}
