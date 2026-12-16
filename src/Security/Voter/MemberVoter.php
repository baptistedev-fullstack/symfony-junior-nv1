<?php

namespace App\Security\Voter;

use App\Entity\Member;
use App\Security\Role;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Décide seul de ce qu'une personne peut faire sur le compte d'un membre.
 *
 * @extends Voter<string, Member|null>
 */
final class MemberVoter extends Voter
{
    /** Sans membre visé, c'est le droit de voir la liste. */
    public const VIEW = 'MEMBER_VIEW';
    public const CHANGE_STATUS = 'MEMBER_CHANGE_STATUS';
    public const CHANGE_ROLE = 'MEMBER_CHANGE_ROLE';
    public const IMPERSONATE = 'MEMBER_IMPERSONATE';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::VIEW => null === $subject || $subject instanceof Member,
            self::CHANGE_STATUS, self::CHANGE_ROLE, self::IMPERSONATE => $subject instanceof Member,
            default => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $refusal = $this->refusal($attribute, $subject, $token);
        if (null !== $refusal) {
            $vote?->addReason($refusal);
        }

        return null === $refusal;
    }

    /**
     * @return string|null la raison du refus, ou null si l'action est permise
     */
    private function refusal(string $attribute, ?Member $member, TokenInterface $token): ?string
    {
        $actor = $token->getUser();
        if (!$actor instanceof Member) {
            return 'Il faut être connecté.';
        }

        // L'adresse est unique : deux objets qui la partagent sont le même membre.
        $isSelf = $actor->getUserIdentifier() === $member?->getUserIdentifier();
        // Par Symfony et non par getRole(), pour suivre la hiérarchie : un responsable est aussi administrateur.
        $isAdmin = $this->accessDecisionManager->decide($token, [Role::Admin->value]);
        $isOwner = $this->accessDecisionManager->decide($token, [Role::Owner->value]);

        return match ($attribute) {
            self::VIEW => $isAdmin ? null : 'Il faut être administrateur.',
            self::CHANGE_STATUS => match (true) {
                !$isAdmin => 'Il faut être administrateur.',
                // Sinon, le dernier responsable pourrait se fermer la porte.
                $isSelf => 'Personne ne change son propre statut.',
                Role::Member !== $member?->getRole() && !$isOwner => 'Seul un responsable agit sur un administrateur ou un responsable.',
                default => null,
            },
            self::CHANGE_ROLE => match (true) {
                !$isOwner => 'Il faut être responsable.',
                $isSelf => 'Personne ne change son propre rôle.',
                default => null,
            },
            self::IMPERSONATE => match (true) {
                !$isAdmin => 'Il faut être administrateur.',
                // Même pour un responsable : les actes d'un administrateur doivent rester les siens.
                Role::Member !== $member?->getRole() => 'Seule l\'identité d\'un simple membre peut être empruntée.',
                !$member->isEnabled() => 'Ce compte est désactivé.',
                default => null,
            },
            default => 'Droit inconnu.',
        };
    }
}
