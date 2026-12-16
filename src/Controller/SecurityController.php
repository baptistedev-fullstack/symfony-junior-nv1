<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'confirmation' => null !== $authenticationUtils->getReAuthenticationAttribute(),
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
