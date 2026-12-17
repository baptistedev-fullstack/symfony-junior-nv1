<?php

namespace App\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;
use Symfony\Component\Security\Http\Firewall\SwitchUserListener;

/**
 * Interdit de passer directement d'un emprunt d'identité à un autre.
 *
 * Symfony le permet : il quitte d'abord l'emprunt en cours, puis vérifie le second avec les droits de l'administrateur.
 * Pendant un emprunt, la personne aurait donc plus de droits que le membre, et un refus la ramènerait à son compte sans prévenir.
 */
final class SingleImpersonation
{
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    #[AsEventListener]
    public function onSwitch(SwitchUserEvent $event): void
    {
        // Au début d'un emprunt, le jeton en place est encore celui de l'administrateur.
        if (!$this->tokenStorage->getToken() instanceof SwitchUserToken) {
            return;
        }

        // Le paramètre est lu dans le même ordre que Symfony : l'adresse, puis le formulaire.
        $request = $event->getRequest();
        $target = $request->query->get('_switch_user') ?? $request->request->get('_switch_user');
        if (SwitchUserListener::EXIT_VALUE !== $target) {
            throw new AccessDeniedException('Un emprunt d\'identité est déjà en cours.');
        }
    }
}
