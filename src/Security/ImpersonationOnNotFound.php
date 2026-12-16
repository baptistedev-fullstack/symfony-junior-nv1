<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Http\Firewall\ContextListener;

/**
 * Garde le bandeau d'emprunt d'identité sur la page 404.
 *
 * Quand aucune route ne correspond, Symfony s'arrête avant le pare-feu et ne sait pas qui est connecté.
 * On lui fait relire la session, avec les mêmes vérifications que sur les autres pages.
 */
final class ImpersonationOnNotFound
{
    public function __construct(
        // Le lecteur de session de « main », notre seul pare-feu qui en a une.
        #[Autowire(service: 'security.context_listener.0')]
        private readonly ContextListener $sessionReader,
    ) {
    }

    #[AsEventListener]
    public function onNotFound(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        // Avec une route, le pare-feu est déjà passé.
        if (!$event->isMainRequest() || !$event->getThrowable() instanceof NotFoundHttpException || $request->attributes->has('_route')) {
            return;
        }

        $this->sessionReader->authenticate(new RequestEvent($event->getKernel(), $request, HttpKernelInterface::MAIN_REQUEST));
    }
}
