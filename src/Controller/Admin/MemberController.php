<?php

namespace App\Controller\Admin;

use App\Entity\Member;
use App\Form\RoleType;
use App\Repository\MemberRepository;
use App\Security\Role;
use App\Security\SensitiveAction;
use App\Security\Voter\MemberVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Chaque page demande au voter le droit qu'elle exige : « access_control » n'est qu'une seconde barrière.
 */
final class MemberController extends AbstractController
{
    /** Neuf chiffres au plus : PostgreSQL répondrait par une erreur à un nombre plus grand que sa colonne. */
    private const ID = '[1-9]\d{0,8}';

    #[IsGranted(MemberVoter::VIEW)]
    #[Route('/admin/membres', name: 'app_admin_members', methods: ['GET'])]
    public function index(MemberRepository $members, #[MapQueryParameter(options: ['min_range' => 1])] int $page = 1): Response
    {
        $total = $members->count();
        $pageCount = max(1, (int) ceil($total / MemberRepository::PER_PAGE));
        if ($page > $pageCount) {
            throw $this->createNotFoundException('Page inexistante.');
        }

        return $this->render('admin/members.html.twig', [
            'members' => $members->findPage($page),
            'total' => $total,
            'page' => $page,
            'page_count' => $pageCount,
        ]);
    }

    #[IsGranted(MemberVoter::VIEW, subject: 'member')]
    #[Route('/admin/membres/{id:member}', name: 'app_admin_member', requirements: ['id' => self::ID], methods: ['GET'])]
    public function show(Member $member): Response
    {
        return $this->render('admin/member.html.twig', ['member' => $member]);
    }

    /**
     * Reçoit le statut voulu, et non l'ordre de l'inverser : un double clic n'annule rien.
     *
     * Limite acceptée : le droit est vérifié au début de la requête. Un membre promu pendant celle-ci peut encore être désactivé ;
     * un responsable peut ensuite le réactiver.
     */
    #[IsGranted(MemberVoter::CHANGE_STATUS, subject: 'member')]
    #[Route('/admin/membres/{id:member}/statut', name: 'app_admin_member_status', requirements: ['id' => self::ID], methods: ['POST'])]
    public function status(Request $request, Member $member, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('member_status', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        match ($request->request->getString('status')) {
            'enabled' => $member->enable(),
            'disabled' => $member->disable(),
            default => throw new BadRequestHttpException('Statut inconnu.'),
        };
        $entityManager->flush();
        $this->addFlash('success', $member->isEnabled() ? 'Le compte est actif.' : 'Le compte est désactivé.');

        return $this->redirectToRoute('app_admin_member', ['id' => $member->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * L'ordre compte, car Symfony s'arrête au premier refus : on ne demande son mot de passe qu'à une personne qui a le droit.
     * Le refus pendant un emprunt est une défense qu'on ne peut pas atteindre aujourd'hui : seul un simple membre peut être emprunté,
     * et le voter le refuse avant.
     */
    #[IsGranted(MemberVoter::CHANGE_ROLE, subject: 'member')]
    #[IsGranted(new Expression(SensitiveAction::NOT_IMPERSONATING), message: SensitiveAction::REFUSAL)]
    #[IsGranted('IS_AUTHENTICATED_VERY_RECENTLY')]
    #[Route('/admin/membres/{id:member}/role', name: 'app_admin_member_role', requirements: ['id' => self::ID], methods: ['GET', 'POST'])]
    public function role(Request $request, Member $member, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(RoleType::class, ['role' => $member->getRole()]);
        $form->handleRequest($request);
        // Un POST sans formulaire n'est pas « soumis » pour Symfony : on le traite comme un envoi vide (422).
        if ($request->isMethod('POST') && !$form->isSubmitted()) {
            $form->submit(null);
        }

        $role = $form->getData()['role'] ?? null;
        if ($form->isSubmitted() && $form->isValid() && $role instanceof Role) {
            if ($role !== $member->getRole()) {
                $member->changeRole($role);
                $entityManager->flush();
                $this->addFlash('success', sprintf('Rôle modifié : %s.', $role->label()));
            }

            return $this->redirectToRoute('app_admin_member', ['id' => $member->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/role.html.twig', ['member' => $member, 'form' => $form]);
    }

    /**
     * Commence ou termine un emprunt d'identité. Le pare-feu répond avant ce contrôleur (« switch_user » dans security.yaml),
     * qui ne reçoit que les envois sans membre lisible.
     */
    #[IsGranted('ROLE_USER')]
    #[Route('/admin/emprunt', name: 'app_impersonate', methods: ['POST'])]
    public function impersonate(): never
    {
        throw new BadRequestHttpException('Membre absent ou illisible.');
    }
}
