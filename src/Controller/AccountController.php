<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\ProfileType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AccountController extends AbstractController
{
    #[Route('/compte', name: 'app_account', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    #[Cache(noStore: true)]
    public function profile(Request $request, EntityManagerInterface $em, ClockInterface $clock): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $form = $this->createForm(ProfileType::class, [
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $user->rename($data['firstName'], $data['lastName'], $clock->now());
            $em->flush();
            $this->addFlash('notice', 'Votre profil a été mis à jour.');

            return $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('account/profile.html.twig', ['email' => $user->getEmail(), 'form' => $form]);
    }
}
