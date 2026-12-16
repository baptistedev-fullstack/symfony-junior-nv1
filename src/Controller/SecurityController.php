<?php

namespace App\Controller;

use App\Security\PasswordConfirmation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    /**
     * Une personne déjà connectée voit aussi le formulaire : Symfony l'envoie ici
     * quand une page demande de confirmer le mot de passe.
     */
    #[Route('/connexion', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(Request $request, AuthenticationUtils $authenticationUtils, PasswordConfirmation $confirmation): Response
    {
        $error = $authenticationUtils->getLastAuthenticationError();
        // Seul un membre connecté peut confirmer : sa session a pu se fermer entre-temps.
        $confirming = null !== $this->getUser() && $confirmation->isAsked($request, afterError: null !== $error);

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $error,
            'confirmation' => $confirming,
            'keep_remember_me' => $confirming && $confirmation->keepsRememberMe($request),
        ]);
    }

    /**
     * POST seulement : un simple lien, ou une image posée sur un autre site, ne déconnecte personne.
     */
    #[Route('/deconnexion', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Le pare-feu intercepte cette adresse avant le contrôleur : voir « logout » dans security.yaml.');
    }
}
