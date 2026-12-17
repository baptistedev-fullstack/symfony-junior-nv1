<?php

namespace App\Controller;

use App\Account\MemberSaver;
use App\Account\RegistrationData;
use App\Entity\Member;
use App\Form\RegistrationType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request, UserPasswordHasherInterface $hasher, Security $security, MemberSaver $saver): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_profile');
        }

        $data = new RegistrationData();
        $form = $this->createForm(RegistrationType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $member = new Member((string) $data->email, (string) $data->name, new DatePoint());
            $member->changePassword($hasher->hashPassword($member, (string) $data->password));

            if ($saver->save($member, $form->get('email'))) {
                // La réponse de Symfony mène à la page demandée avant l'inscription, sinon au profil.
                $response = $security->login($member, 'form_login', 'main') ?? $this->redirectToRoute('app_profile');

                return $response->setStatusCode(Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('registration/register.html.twig', ['form' => $form]);
    }
}
