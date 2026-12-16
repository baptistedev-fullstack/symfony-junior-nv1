<?php

namespace App\Controller;

use App\Account\RegistrationData;
use App\Entity\Member;
use App\Form\RegistrationType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request, UserPasswordHasherInterface $hasher, Security $security, EntityManagerInterface $entityManager): Response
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
            $entityManager->persist($member);

            try {
                $entityManager->flush();

                // La réponse de Symfony mène à la page demandée avant l'inscription, sinon au profil.
                $response = $security->login($member, 'form_login', 'main') ?? $this->redirectToRoute('app_profile');

                return $response->setStatusCode(Response::HTTP_SEE_OTHER);
            } catch (UniqueConstraintViolationException) {
                // Une autre inscription a pris l'adresse entre la validation et l'enregistrement.
                $form->get('email')->addError(new FormError(RegistrationData::EMAIL_TAKEN));
            }
        }

        return $this->render('registration/register.html.twig', ['form' => $form]);
    }
}
