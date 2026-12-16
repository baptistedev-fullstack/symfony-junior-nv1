<?php

namespace App\Account;

use App\Entity\Member;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;

/**
 * Enregistre un membre dont l'adresse vient d'être saisie.
 */
final class MemberSaver
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param FormInterface<mixed> $emailField le champ qui reçoit l'erreur
     *
     * @return bool faux si quelqu'un a pris l'adresse entre la validation et l'enregistrement
     */
    public function save(Member $member, FormInterface $emailField): bool
    {
        $this->entityManager->persist($member);

        try {
            $this->entityManager->flush();

            return true;
        } catch (UniqueConstraintViolationException) {
            $emailField->addError(new FormError(EmailData::EMAIL_TAKEN));

            return false;
        }
    }
}
