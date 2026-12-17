<?php

namespace App\Entity;

use App\Repository\MemberRepository;
use App\Security\Role;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: MemberRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
class Member implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private string $email;

    /** Hash du mot de passe, jamais le mot de passe. */
    #[ORM\Column]
    private string $password = '';

    #[ORM\Column]
    private bool $enabled = true;

    #[ORM\Column]
    private DatePoint $registeredAt;

    public function __construct(
        string $email,
        #[ORM\Column(length: 50)]
        private string $name,
        DatePoint $registeredAt,
        #[ORM\Column(length: 20, enumType: Role::class)]
        private Role $role = Role::Member,
    ) {
        $this->email = self::normalizeEmail($email);
        // Doctrine enregistre l'heure sans fuseau : on convertit une fois pour toutes en UTC.
        $this->registeredAt = $registeredAt->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * Même règle à l'inscription, à la connexion et en ligne de commande : une adresse n'a qu'une seule écriture.
     *
     * @return non-empty-string
     *
     * @throws \InvalidArgumentException si l'adresse est illisible, vide ou entourée d'espaces invisibles
     */
    public static function normalizeEmail(string $email): string
    {
        // mb_strtolower() remplacerait un octet invalide par « ? » : deux saisies différentes deviendraient la même adresse.
        // L'octet nul est refusé avant le nettoyage, qui l'aurait retiré au bord.
        if (!mb_check_encoding($email, 'UTF-8') || str_contains($email, "\0")) {
            throw new \InvalidArgumentException('L\'adresse email contient des caractères illisibles.');
        }

        // trim(), comme le formulaire de connexion, et non mb_trim() : la limite de tentatives compte à part une adresse
        // entourée d'un espace invisible. Si elle ouvrait le même compte, elle donnerait de nouveaux essais.
        $trimmed = trim($email);
        if ('' === $trimmed) {
            throw new \InvalidArgumentException('L\'adresse email est vide.');
        }
        if (mb_trim($trimmed) !== $trimmed) {
            throw new \InvalidArgumentException('L\'adresse email est entourée d\'espaces invisibles.');
        }

        return mb_strtolower($trimmed);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function changeEmail(string $email): void
    {
        $this->email = self::normalizeEmail($email);
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    /**
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        // Déjà normalisée à l'écriture : la repasser ici garantit à PHPStan l'identifiant non vide qu'exige Symfony.
        return self::normalizeEmail($this->email);
    }

    public function getRole(): Role
    {
        return $this->role;
    }

    public function changeRole(Role $role): void
    {
        $this->role = $role;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        return [$this->role->value];
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): string
    {
        return $this->password;
    }

    public function changePassword(string $hash): void
    {
        $this->password = $hash;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function enable(): void
    {
        $this->enabled = true;
    }

    public function disable(): void
    {
        $this->enabled = false;
    }

    public function getRegisteredAt(): DatePoint
    {
        return $this->registeredAt;
    }

    /**
     * La session ne garde pas le vrai hash : seulement son empreinte CRC32C, ce qui suffit à fermer la session si le mot de passe change.
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }
}
