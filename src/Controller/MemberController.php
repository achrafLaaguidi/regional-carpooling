<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\{BookingStatus, BusinessError, TripStatus};
use App\Exception\BusinessRuleViolation;
use App\Form\ReviewType;
use App\Repository\{BookingReadRepository, ReviewReadRepository, UserRepository};
use App\Service\ReviewService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class MemberController extends AbstractController
{
    #[Route('/membres/{id<\d+>}', name: 'app_member_show', methods: ['GET'])]
    public function show(int $id, Request $request, UserRepository $users, ReviewReadRepository $reviews): Response
    {
        $member = $users->find($id) ?? throw $this->createNotFoundException();
        $page = min(100_000, max(1, $request->query->getInt('page', 1)));
        $rows = $reviews->received($id, ($page - 1) * 20);

        return $this->render('member/show.html.twig', [
            'id' => $id, 'displayName' => (string) $member, 'summary' => $reviews->summary($id),
            'reviews' => array_slice($rows, 0, 20), 'page' => $page, 'next' => count($rows) > 20,
        ]);
    }

    #[Route('/reservations/{id<\d+>}/avis', name: 'app_review', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    #[Cache(noStore: true)]
    public function review(int $id, Request $request, BookingReadRepository $bookings, ReviewService $reviews): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $actor = $user->getId();
        $trip = $bookings->reviewTarget($id, $actor) ?? throw $this->createNotFoundException();
        if (!ReviewService::isJourneyCompleted(TripStatus::from($trip['trip_status']), BookingStatus::from($trip['status']))) {
            throw $this->createAccessDeniedException('Seul un trajet effectué peut être évalué.');
        }
        $return = $trip['driver_id'] === $actor ? ['app_driver_trip', ['id' => $trip['trip_id']]] : ['app_passenger_booking', ['id' => $id]];
        if ($bookings->hasReview($id, $actor)) {
            $this->addFlash('notice', 'Vous avez déjà évalué ce trajet.');

            return $this->redirectToRoute(...$return, status: 303);
        }
        $form = $this->createForm(ReviewType::class, options: ['csrf_token_id' => 'review_'.$id])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            try {
                $reviews->submitReview($actor, $id, $data['rating'], $data['comment']);
                $this->addFlash('notice', 'Votre avis a été publié.');

                return $this->redirectToRoute(...$return, status: 303);
            } catch (BusinessRuleViolation $e) {
                $form->addError(new FormError(match ($e->reason) {
                    BusinessError::DUPLICATE_REVIEW => 'Vous avez déjà déposé un avis.',
                    BusinessError::TEMPORARY_CONFLICT => 'Le trajet est occupé. Réessayez.',
                    default => 'Cet avis n’a pas pu être publié.',
                }));
            }
        }

        return $this->render('member/review.html.twig', ['form' => $form, 'trip' => $trip]);
    }
}
