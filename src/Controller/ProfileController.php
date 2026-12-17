<?php

namespace App\Controller;

use App\Account\EmailData;
use App\Account\MemberSaver;
use App\Account\PasswordData;
use App\Account\ProfileData;
use App\Entity\Member;
use App\Form\EmailChangeType;
use App\Form\NewPasswordType;
use App\Form\ProfileType;
use App\Security\PasswordConfirmation;
use App\Security\SensitiveAction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\RememberMe\RememberMeHandlerInterface;

/**
 * Chaque formulaire remplit un objet de saisie, et non le membre connecté : sinon une saisie refusée
 * changerait déjà le membre affiché dans la page, et celui que Symfony garde en session.
 */
#[IsGranted('ROLE_USER')]
final class ProfileController extends AbstractController
{
    #[Route('/profil', name: 'app_profile', methods: ['GET'])]
    public function show(#[CurrentUser] Member $member): Response
    {
        return $this->render('profile/show.html.twig', ['member' => $member]);
    }

    #[Route('/profil/modifier', name: 'app_profile_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, #[CurrentUser] Member $member, EntityManagerInterface $entityManager): Response
    {
        $data = new ProfileData();
        $data->name = $member->getName();
        $form = $this->createForm(ProfileType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($data->name === $member->getName()) {
                return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
            }

            $member->rename((string) $data->name);
            $entityManager->flush();
            $this->addFlash('success', 'Profil modifié.');

            return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('profile/edit.html.twig', ['form' => $form]);
    }

    /**
     * Après cinq minutes, un envoi est refusé sans être gardé : la personne confirme puis recommence. Elle arrive
     * sur son profil ou, si elle avait abandonné une confirmation, sur la page demandée à ce moment-là.
     */
    #[IsGranted(new Expression(SensitiveAction::NOT_IMPERSONATING), message: SensitiveAction::REFUSAL)]
    #[IsGranted('IS_AUTHENTICATED_VERY_RECENTLY')]
    #[Route('/profil/email', name: 'app_profile_email', methods: ['GET', 'POST'])]
    public function email(Request $request, #[CurrentUser] Member $member, MemberSaver $saver, RememberMeHandlerInterface $rememberMe): Response
    {
        $data = new EmailData($member->getId());
        $data->email = $previousEmail = $member->getEmail();
        $form = $this->createForm(EmailChangeType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // EmailData a déjà donné à la saisie la même écriture qu'en base.
            if ($data->email === $previousEmail) {
                return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
            }

            $member->changeEmail((string) $data->email);

            if ($saver->save($member, $form->get('email'))) {
                $this->renewAccess($request, $member, $rememberMe);
                $this->addFlash('success', 'Adresse email modifiée.');

                return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
            }

            // Le membre va être gardé en session : avec l'adresse d'un autre, la requête suivante le déconnecterait.
            $member->changeEmail($previousEmail);
        }

        return $this->render('profile/email.html.twig', ['form' => $form]);
    }

    /**
     * L'ancien mot de passe n'est pas redemandé : il vient d'être saisi, au plus cinq minutes plus tôt.
     */
    #[IsGranted(new Expression(SensitiveAction::NOT_IMPERSONATING), message: SensitiveAction::REFUSAL)]
    #[IsGranted('IS_AUTHENTICATED_VERY_RECENTLY')]
    #[Route('/profil/mot-de-passe', name: 'app_profile_password', methods: ['GET', 'POST'])]
    public function password(Request $request, #[CurrentUser] Member $member, UserPasswordHasherInterface $hasher, EntityManagerInterface $entityManager, RememberMeHandlerInterface $rememberMe): Response
    {
        $data = new PasswordData();
        $form = $this->createForm(NewPasswordType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $member->changePassword($hasher->hashPassword($member, (string) $data->password));
            $entityManager->flush();
            // Symfony ferme les autres sessions : leur mot de passe n'est plus celui de la base.
            $this->renewAccess($request, $member, $rememberMe);
            $this->addFlash('success', 'Mot de passe modifié. Vos autres appareils sont déconnectés.');

            return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('profile/password.html.twig', ['form' => $form]);
    }

    /**
     * Garde cet appareil connecté après un changement d'email ou de mot de passe, et lui seul.
     */
    private function renewAccess(Request $request, Member $member, RememberMeHandlerInterface $rememberMe): void
    {
        // Symfony ne renouvelle la session qu'à la connexion. Celle-ci va être mise à jour : sans nouvel identifiant,
        // une copie volée de son cookie resterait connectée.
        $request->getSession()->migrate(true);

        // Le cookie « se souvenir de moi » est signé avec l'email et le mot de passe : les anciens ne valent plus rien.
        // Cet appareil en reçoit un nouveau, seulement s'il en avait un.
        if (PasswordConfirmation::hasRememberMeCookie($request)) {
            $rememberMe->createRememberMeCookie($member);
        }
    }
}
