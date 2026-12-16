<?php

namespace App\Account;

use App\Entity\Member;
use App\Form\PlainTextTransformer;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * La saisie du formulaire d'inscription : un Member à moitié rempli n'existe donc jamais.
 *
 * Le groupe « Database » n'est vérifié que si toutes les autres contraintes passent.
 * Sequentially : chaque champ n'affiche qu'un message, le premier qui échoue.
 */
#[Assert\GroupSequence(['RegistrationData', 'Database'])]
#[UniqueEntity(fields: ['email'], entityClass: Member::class, message: self::EMAIL_TAKEN, groups: ['Database'])]
class RegistrationData
{
    public const EMAIL_TAKEN = 'Un compte existe déjà avec cette adresse.';

    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Indiquez votre nom.'),
        new Assert\Length(min: 2, max: 50, minMessage: 'Le nom doit contenir entre 2 et 50 caractères.', maxMessage: 'Le nom doit contenir entre 2 et 50 caractères.'),
    ])]
    public ?string $name = null {
        set(?string $value) => null === $value ? null : mb_trim($value);
    }

    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Indiquez votre adresse email.', normalizer: 'mb_trim'),
        new Assert\Email(message: 'Cette adresse email n\'est pas valide.'),
        new Assert\Length(max: 180, maxMessage: 'Cette adresse email n\'est pas valide.'),
    ])]
    public ?string $email = null {
        set(?string $value) {
            try {
                // Même écriture qu'en base, sinon la recherche d'un compte existant ne trouverait rien.
                $this->email = null === $value ? null : Member::normalizeEmail($value);
            } catch (\InvalidArgumentException) {
                // Adresse refusée par Member : gardée telle quelle, les contraintes ci-dessus la refusent avec un message.
                $this->email = $value;
            }
        }
    }

    /**
     * Mot de passe en clair, aux octets exacts de la saisie : ni nettoyé ni normalisé.
     */
    #[Assert\Sequentially([
        new Assert\NotBlank(message: 'Choisissez un mot de passe.'),
        new Assert\Length(min: 12, minMessage: 'Le mot de passe doit contenir au moins 12 caractères.', charsetMessage: PlainTextTransformer::MESSAGE),
        // En octets, comme la limite du hachage : au-delà, celui-ci lève une exception.
        new Assert\Length(max: 4096, maxMessage: 'Le mot de passe est trop long.', countUnit: Assert\Length::COUNT_BYTES),
        new Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM, message: 'Ce mot de passe est trop facile à deviner.'),
    ])]
    public ?string $password = null;
}
