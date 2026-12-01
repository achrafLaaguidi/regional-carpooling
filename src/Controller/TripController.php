<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\TripPortion;
use App\Entity\User;
use App\Enum\{BusinessError, TripStatus};
use App\Exception\BusinessRuleViolation;
use App\Geo\TripRouting;
use App\Form\BookingType;
use App\Repository\{ReviewReadRepository, TripRepository};
use App\Service\{AvailabilityService, BookingService, PricingService};
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Cache(noStore: true)]
final class TripController extends AbstractController
{
    #[Route('/trajets/{id<\d+>}', name: 'app_trip_show', methods: ['GET'])]
    public function show(
        int $id, Request $request, TripRepository $trips, AvailabilityService $availability,
        PricingService $pricing, ReviewReadRepository $reviews, ClockInterface $clock, TripRouting $routing,
    ): Response {
        $trip = $trips->withItineraries([$id])[$id] ?? null;
        if ($trip === null || !in_array($trip->getStatus(), [TripStatus::PUBLISHED, TripStatus::IN_PROGRESS], true)) {
            throw $this->createNotFoundException();
        }
        $stops = $trip->getStops();
        $from = $request->query->getInt('from', $stops[0]->getId());
        $to = $request->query->getInt('to', $stops[count($stops) - 1]->getId());
        $quantity = $request->query->getInt('quantity', 1);
        $portion = $price = $error = null;
        $available = 0;
        $form = null;
        try {
            $portion = TripPortion::resolve($trip, $from, $to);
            $available = $availability->remaining($portion);
            $price = $pricing->quote($portion, $quantity);
            $user = $this->getUser();
            if ($user instanceof User && $trip->getDriver()->getId() !== $user->getId()
                && BookingService::isOpenToNewReservations($trip, $clock->now())
                && $quantity <= $available
            ) {
                $form = $this->bookingForm($id, ['from' => $from, 'to' => $to, 'quantity' => $quantity]);
            }
        } catch (BusinessRuleViolation $e) {
            $error = self::message($e->reason);
        }

        return $this->render('trip/show.html.twig', [
            'trip' => $trip, 'map' => $routing->view($trip), 'portion' => $portion, 'price' => $price, 'available' => $available,
            'from' => $from, 'to' => $to, 'quantity' => $quantity, 'error' => $error, 'bookingForm' => $form,
            'rating' => $reviews->summary($trip->getDriver()->getId()),
        ]);
    }

    #[Route('/trajets/{id<\d+>}/reserver', name: 'app_trip_book', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function book(int $id, Request $request, BookingService $booking): Response
    {
        $form = $this->bookingForm($id)->handleRequest($request);
        $actor = $this->getUser();
        if (!$actor instanceof User) {
            throw $this->createAccessDeniedException();
        }
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('trip/booking_error.html.twig', [
                'message' => 'Le formulaire est invalide ou expiré. Aucune réservation n’a été créée.', 'id' => $id,
            ], new Response(status: 422));
        }
        $data = $form->getData();
        try {
            $record = $booking->reserve($actor->getId(), $id, (int) $data['from'], (int) $data['to'], (int) $data['quantity'], $data['operationId']);
            $this->addFlash('notice', 'Réservation retrouvée ou confirmée. Le paiement est simulé.');

            return $this->redirectToRoute('app_passenger_booking', ['id' => $record->getId()], 303);
        } catch (BusinessRuleViolation $e) {
            return $this->render('trip/booking_error.html.twig', [
                'message' => self::message($e->reason), 'id' => $id,
                'retry' => $e->reason === BusinessError::TEMPORARY_CONFLICT ? $form : null,
            ], new Response(status: match ($e->reason) {
                BusinessError::ACCESS_DENIED => 403,
                BusinessError::NOT_FOUND => 404,
                BusinessError::IDEMPOTENCY_CONFLICT, BusinessError::TEMPORARY_CONFLICT, BusinessError::INSUFFICIENT_SEATS => 409,
                default => 422,
            }));
        }
    }

    private function bookingForm(int $id, ?array $data = null): FormInterface
    {
        return $this->createForm(BookingType::class, $data, ['action' => $this->generateUrl('app_trip_book', ['id' => $id])]);
    }

    private static function message(BusinessError $error): string
    {
        return match ($error) {
            BusinessError::IDEMPOTENCY_CONFLICT => 'Cette demande a déjà été utilisée avec des paramètres différents.',
            BusinessError::TEMPORARY_CONFLICT => 'Le trajet est occupé. Réessayez la même demande.',
            BusinessError::INSUFFICIENT_SEATS => 'Il ne reste pas assez de places sur cette portion.',
            BusinessError::PAYMENT_DECLINED => 'Le paiement simulé a été refusé. Aucun débit n’a été effectué.',
            BusinessError::INVALID_PORTION => 'Choisissez des arrêts dans le bon ordre sur ce trajet.',
            BusinessError::INVALID_PRICE => 'Le nombre de places ou le montant demandé est hors limites.',
            BusinessError::ACCESS_DENIED => 'Vous ne pouvez pas réserver ce trajet.',
            default => 'Ce trajet ne peut plus être réservé.',
        };
    }
}
