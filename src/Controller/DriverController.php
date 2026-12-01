<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Time;
use App\Entity\User;
use App\Enum\{BusinessError, TripStatus};
use App\Exception\BusinessRuleViolation;
use App\Geo\TripRouting;
use App\Form\{DraftTripType, VehicleType};
use App\Repository\{BookingReadRepository, TripRepository};
use App\Service\{CancellationService, DraftTripEditor, DriverGarage, TripLifecycleService};
use Doctrine\DBAL\Exception\{ForeignKeyConstraintViolationException, UniqueConstraintViolationException};
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/conducteur')]
#[IsGranted('ROLE_USER')]
#[Cache(noStore: true)]
final class DriverController extends AbstractController
{
    #[Route('', name: 'app_driver', methods: ['GET'])]
    public function index(Request $request, TripRepository $trips, DriverGarage $garage): Response
    {
        $actor = $this->actor();
        $history = $request->query->getString('view') === 'history';
        $page = self::page($request);
        $rows = $trips->forDriver($actor, $history, ($page - 1) * 20);

        return $this->render('driver/index.html.twig', [
            'trips' => array_slice($rows, 0, 20), 'vehicles' => $garage->list($actor),
            'history' => $history, 'page' => $page, 'next' => count($rows) > 20,
        ]);
    }

    #[Route('/vehicules/nouveau', name: 'app_driver_vehicle_new', methods: ['GET', 'POST'])]
    #[Route('/vehicules/{id<\d+>}/modifier', name: 'app_driver_vehicle_edit', methods: ['GET', 'POST'])]
    public function vehicle(Request $request, DriverGarage $garage, ?int $id = null): Response
    {
        $actor = $this->actor();
        $vehicle = $id === null ? null : $this->owned(fn () => $garage->owned($actor, $id));
        $data = $vehicle === null ? null : [
            'brand' => $vehicle->getBrand(), 'model' => $vehicle->getModel(), 'color' => $vehicle->getColor(),
        ];
        $form = $this->createForm(VehicleType::class, $data, [
            'creating' => $vehicle === null, 'csrf_token_id' => 'driver_vehicle_'.($id ?? 'new'),
        ])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $garage->save($actor, $id, $form->getData());
                $this->addFlash('notice', 'Véhicule enregistré.');

                return $this->redirectToRoute('app_driver', status: 303);
            } catch (UniqueConstraintViolationException) {
                $form->addError(new FormError('Cette immatriculation n’est pas disponible.'));
            } catch (\InvalidArgumentException) {
                $form->addError(new FormError('Vérifiez les informations saisies.'));
            }
        }

        return $this->render('driver/vehicle.html.twig', ['form' => $form, 'vehicle' => $vehicle]);
    }

    #[Route('/vehicules/{id<\d+>}/supprimer', name: 'app_driver_vehicle_delete', methods: ['POST'])]
    public function removeVehicle(int $id, Request $request, DriverGarage $garage): Response
    {
        $actor = $this->actor();
        $this->owned(fn () => $garage->owned($actor, $id));
        $this->requireToken($request, 'driver_vehicle_delete_'.$id);
        try {
            $garage->remove($actor, $id);
            $this->addFlash('notice', 'Véhicule supprimé.');
        } catch (\DomainException|ForeignKeyConstraintViolationException) {
            $this->addFlash('error', 'Un véhicule utilisé par un trajet ne peut pas être supprimé.');
        }

        return $this->redirectToRoute('app_driver', status: 303);
    }

    #[Route('/trajets/nouveau', name: 'app_driver_trip_new', methods: ['GET', 'POST'])]
    #[Route('/trajets/{id<\d+>}/modifier', name: 'app_driver_trip_edit', methods: ['GET', 'POST'])]
    public function draft(Request $request, DraftTripEditor $editor, ?int $id = null): Response
    {
        $actor = $this->actor();
        $trip = $id === null ? null : $this->owned(fn () => $editor->owned($actor, $id));
        if ($trip !== null && ($trip->getStatus() !== TripStatus::DRAFT || $trip->getItineraryLockedAt() !== null)) {
            throw $this->createAccessDeniedException('Seul un brouillon non verrouillé peut être modifié.');
        }
        $form = $this->createForm(DraftTripType::class, $trip === null ? ['stops' => [[], []]] : $editor->formData($trip), [
            'creating' => $trip === null, 'owner' => $actor, 'csrf_token_id' => 'driver_trip_'.($id ?? 'new'),
        ])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            try {
                if ($id === null) {
                    $id = $editor->create($actor, $data['vehicle']->getId(), $data['capacity'], $data['stops'])->getId();
                } else {
                    $editor->replace($actor, $id, $data['capacity'], $data['stops']);
                }
                $this->addFlash('notice', 'Brouillon enregistré.');

                return $this->redirectToRoute('app_driver_trip', ['id' => $id], 303);
            } catch (\InvalidArgumentException|\DomainException|ForeignKeyConstraintViolationException) {
                $form->addError(new FormError('Vérifiez les horaires, les villes, la capacité et les prix. Le brouillon n’a pas été modifié.'));
            }
        }

        return $this->render('driver/draft.html.twig', ['form' => $form, 'trip' => $trip]);
    }

    #[Route('/trajets/{id<\d+>}', name: 'app_driver_trip', methods: ['GET'])]
    public function trip(
        int $id, Request $request, DraftTripEditor $editor, TripRepository $trips, BookingReadRepository $bookings, ClockInterface $clock, TripRouting $routing,
    ): Response {
        $actor = $this->actor();
        $this->owned(fn () => $editor->owned($actor, $id));
        $trip = $trips->withItineraries([$id])[$id] ?? throw $this->createNotFoundException();
        $page = self::page($request);
        $rows = $bookings->passengers($id, $actor, ($page - 1) * 20);
        $stops = $trip->getStops();
        $now = Time::utc($clock->now());
        $departure = ($stops[0] ?? null)?->getScheduledDepartureAt();
        $arrival = ($stops[count($stops) - 1] ?? null)?->getScheduledArrivalAt();
        $actions = match ($trip->getStatus()) {
            TripStatus::DRAFT => ['publier' => 'Publier', 'annuler' => 'Annuler le brouillon'],
            TripStatus::PUBLISHED => $departure !== null && $now >= $departure ? ['demarrer' => 'Démarrer'] : ['annuler' => 'Annuler le trajet'],
            TripStatus::IN_PROGRESS => $arrival !== null && $now >= $arrival ? ['terminer' => 'Terminer'] : [],
            default => [],
        };

        return $this->render('driver/trip.html.twig', [
            'trip' => $trip, 'map' => $routing->view($trip), 'passengers' => array_slice($rows, 0, 20), 'actions' => $actions,
            'page' => $page, 'next' => count($rows) > 20,
        ]);
    }

    #[Route('/trajets/{id<\d+>}/{action<publier|demarrer|terminer|annuler>}', name: 'app_driver_transition', methods: ['POST'])]
    public function transition(
        int $id, string $action, Request $request, DraftTripEditor $editor, TripLifecycleService $lifecycle, CancellationService $cancellations,
    ): Response {
        $actor = $this->actor();
        $this->owned(fn () => $editor->owned($actor, $id));
        $this->requireToken($request, 'driver_'.$action.'_'.$id);
        try {
            match ($action) {
                'publier' => $lifecycle->publish($actor, $id),
                'demarrer' => $lifecycle->start($actor, $id),
                'terminer' => $lifecycle->complete($actor, $id),
                'annuler' => $cancellations->cancelDriverTrip($actor, $id, $request->request->getString('reason')),
            };
            $this->addFlash('notice', 'État du trajet mis à jour.');
        } catch (BusinessRuleViolation $e) {
            $this->addFlash('error', $e->reason === BusinessError::TEMPORARY_CONFLICT
                ? 'Le trajet est occupé. Réessayez.' : 'Action refusée. Vérifiez l’état du trajet, les horaires ou le motif.');
        }

        return $this->redirectToRoute('app_driver_trip', ['id' => $id], 303);
    }

    private function actor(): int
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user->getId();
    }

    private function owned(callable $lookup): object
    {
        try {
            return $lookup();
        } catch (BusinessRuleViolation $e) {
            throw $this->createNotFoundException(previous: $e);
        }
    }

    private function requireToken(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de formulaire invalide.');
        }
    }

    private static function page(Request $request): int
    {
        return min(100_000, max(1, $request->query->getInt('page', 1)));
    }
}
