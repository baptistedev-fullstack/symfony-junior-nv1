<?php

namespace App\Account;

use App\Entity\Member;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * La saisie d'une adresse email, avec toutes ses règles ; RegistrationData en hérite.
 *
 * Le groupe « Database » n'est vérifié que si toutes les autres contraintes passent.
 */
#[Assert\GroupSequence(['EmailData', 'Database'])]
#[UniqueEntity(fields: ['email'], entityClass: Member::class, identifierFieldNames: ['id'], message: self::EMAIL_TAKEN, groups: ['Database'])]
class EmailData
{
    public const EMAIL_TAKEN = 'Un compte existe déjà avec cette adresse.';

    // Sequentially : le champ n'affiche qu'un message, le premier qui échoue.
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
     * @param int|null $id le membre qui change d'adresse, pour que la sienne ne soit pas « déjà prise » ; null à l'inscription
     */
    public function __construct(
        public readonly ?int $id = null,
    ) {
    }
}
