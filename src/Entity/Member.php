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
     */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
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
        // Symfony exige un identifiant non vide : mieux vaut échouer qu'ouvrir une session sans identité.
        return '' !== $this->email ? $this->email : throw new \LogicException('Un membre doit avoir une adresse email.');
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
