<?php

namespace App\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * Dit si la page de connexion sert à confirmer le mot de passe d'un membre déjà connecté.
 *
 * Symfony garde sa demande en session jusqu'à la connexion suivante, même si la personne abandonne.
 * Ici, elle vaut pour un seul affichage, puis pour chaque mot de passe erroné : ouvrir la page
 * de soi-même, ou la recharger, montre la connexion ordinaire.
 */
final class PasswordConfirmation
{
    /** Nom par défaut du cookie « se souvenir de moi ». */
    private const REMEMBER_ME_COOKIE = 'REMEMBERME';

    /** En session : absent hors confirmation, sinon vrai si la personne avait ce cookie. */
    private const SESSION_KEY = 'password_confirmation';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * @param bool $afterError la page s'affiche après un essai refusé
     */
    public function isAsked(Request $request, bool $afterError): bool
    {
        $session = $request->getSession();

        if (null !== $session->remove(SecurityRequestAttributes::RE_AUTHENTICATION_ATTRIBUTE)) {
            // Retenu dès maintenant : Symfony efface le cookie à chaque mot de passe erroné.
            $session->set(self::SESSION_KEY, self::hasRememberMeCookie($request));
        } elseif (!$afterError) {
            $session->remove(self::SESSION_KEY);
        }

        return $session->has(self::SESSION_KEY);
    }

    public function keepsRememberMe(Request $request): bool
    {
        return true === $request->getSession()->get(self::SESSION_KEY);
    }

    /**
     * La présence du cookie suffit, sans vérifier sa signature : la réponse ne sert qu'à en refaire un pour
     * le membre déjà reconnu par son mot de passe. Un faux cookie ne donne donc accès à aucun autre compte.
     */
    public static function hasRememberMeCookie(Request $request): bool
    {
        return $request->cookies->has(self::REMEMBER_ME_COOKIE);
    }

    #[AsEventListener]
    public function onLogin(LoginSuccessEvent $event): void
    {
        $session = $event->getRequest()->getSession();
        $session->remove(self::SESSION_KEY);

        $previous = $event->getPreviousToken();
        if (null === $previous) {
            return;
        }

        if ($previous->getUserIdentifier() !== $event->getUser()->getUserIdentifier()) {
            // Un autre membre se connecte : la page demandée par le premier ne le concerne pas.
            $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_profile')));
        } elseif ($previous::class === $event->getAuthenticatedToken()::class) {
            // Le seul cas où Symfony garde l'identifiant de session : le même membre, déjà connecté par mot de passe.
            // Sans ce changement, une copie volée du cookie de session profiterait de la preuve récente.
            $session->migrate(true);
        }
    }
}
