<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\{CancellationPolicy, Time};
use App\Entity\User;
use App\Enum\{BookingStatus, BusinessError, TripStatus};
use App\Exception\BusinessRuleViolation;
use App\Repository\BookingReadRepository;
use App\Service\CancellationService;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Cache(noStore: true)]
final class PassengerController extends AbstractController
{
    #[Route('/passager', name: 'app_passenger', methods: ['GET'])]
    public function index(Request $request, BookingReadRepository $bookings): Response
    {
        $history = $request->query->getString('view') === 'history';
        $page = min(100_000, max(1, $request->query->getInt('page', 1)));
        $rows = $bookings->forPassenger($this->actor(), $history, ($page - 1) * 20);

        return $this->render('passenger/index.html.twig', [
            'bookings' => array_slice($rows, 0, 20), 'history' => $history, 'page' => $page, 'next' => count($rows) > 20,
        ]);
    }

    #[Route('/passager/reservations/{id<\d+>}', name: 'app_passenger_booking', methods: ['GET'])]
    public function show(int $id, BookingReadRepository $bookings, ClockInterface $clock): Response
    {
        $actor = $this->actor();
        $booking = $bookings->owned($id, $actor) ?? throw $this->createNotFoundException();
        $refund = null;
        try {
            $refund = CancellationPolicy::refundForBooking(
                BookingStatus::from($booking['status']), TripStatus::from($booking['trip_status']), $booking['total_price_cents'],
                $booking['departure'] === null ? null : new DateTimeImmutable($booking['departure'], new DateTimeZone('UTC')),
                Time::utc($clock->now()),
            );
        } catch (BusinessRuleViolation) {
            // No cancellation action if the policy no longer allows it.
        }

        return $this->render('passenger/show.html.twig', [
            'booking' => $booking, 'refund' => $refund,
            'reviewable' => $booking['status'] === 'completed' && $booking['trip_status'] === 'completed' && !$bookings->hasReview($id, $actor),
        ]);
    }

    #[Route('/passager/reservations/{id<\d+>}/annuler', name: 'app_passenger_cancel', methods: ['POST'])]
    public function cancel(int $id, Request $request, BookingReadRepository $bookings, CancellationService $cancellations): Response
    {
        $actor = $this->actor();
        if ($bookings->owned($id, $actor) === null) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('passenger_cancel_'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de formulaire invalide.');
        }
        try {
            $refund = $cancellations->cancelPassengerBooking($actor, $id, $request->request->getString('reason'));
            $this->addFlash('notice', sprintf('Réservation annulée. Remboursement simulé : %s MAD.', number_format($refund / 100, 2, ',', ' ')));
        } catch (BusinessRuleViolation $e) {
            $this->addFlash('error', $e->reason === BusinessError::TEMPORARY_CONFLICT
                ? 'Le trajet est occupé. Réessayez.' : 'L’annulation a été refusée : vérifiez l’état, l’heure d’embarquement et le motif.');
        }

        return $this->redirectToRoute('app_passenger_booking', ['id' => $id], 303);
    }

    private function actor(): int
    {
        $actor = $this->getUser();
        if (!$actor instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $actor->getId();
    }
}
