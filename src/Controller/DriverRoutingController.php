<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\{Trip, User};
use App\Exception\BusinessRuleViolation;
use App\Geo\{MapFailure, TripRouting};
use App\Repository\TripRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Cache(noStore: true)]
final class DriverRoutingController extends AbstractController
{
    #[Route('/conducteur/trajets/{id<\d+>}/itineraire', name: 'app_driver_route', methods: ['GET', 'POST'])]
    public function preview(int $id, Request $request, TripRepository $trips, TripRouting $routing): Response
    {
        [$trip, $actor] = $this->owned($id, $trips);
        $fetch = $request->isMethod('POST');
        if ($fetch) {
            $this->verifyToken($request, 'route_preview_'.$id);
        }
        $preview = $error = null;
        try {
            $preview = $routing->inspect($trip, $actor, $fetch);
        } catch (MapFailure $failure) {
            $error = self::message($failure->reason);
        }

        return $this->render('driver/route.html.twig', [
            'trip' => $trip, 'preview' => $preview, 'error' => $error, 'map' => $routing->view($trip),
        ]);
    }

    #[Route('/conducteur/trajets/{id<\d+>}/itineraire/appliquer', name: 'app_driver_route_apply', methods: ['POST'])]
    public function apply(int $id, Request $request, TripRepository $trips, TripRouting $routing): Response
    {
        [$trip, $actor] = $this->owned($id, $trips);
        $this->verifyToken($request, 'route_apply_'.$id);
        try {
            $routing->apply($trip, $actor, $request->request->getString('fingerprint'), $request->request->getString('mode'), $request->request->all('prices'));
            $this->addFlash('notice', 'Distances routières enregistrées. Seuls les prix explicitement choisis ont été appliqués.');
        } catch (MapFailure $failure) {
            $this->addFlash('error', self::message($failure->reason));
        } catch (BusinessRuleViolation) {
            $this->addFlash('error', 'Le trajet n’a pas été modifié. Réessayez après le conflit.');
        }

        return $this->redirectToRoute('app_driver_route', ['id' => $id], 303);
    }

    /** @return array{Trip, int} */
    private function owned(int $id, TripRepository $trips): array
    {
        $actor = $this->getUser();
        $trip = $trips->withItineraries([$id])[$id] ?? null;
        if (!$actor instanceof User || $trip === null || $trip->getDriver()->getId() !== $actor->getId()) {
            throw $this->createNotFoundException();
        }

        return [$trip, $actor->getId()];
    }

    private function verifyToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de formulaire invalide.');
        }
    }

    private static function message(string $reason): string
    {
        return match ($reason) {
            'missing_coordinates' => 'Certaines villes n’ont pas de coordonnées. Le barème manuel reste disponible.',
            'locked' => 'Seul un brouillon non verrouillé peut recevoir des distances ou des prix.',
            'stale' => 'Le trajet ou son aperçu a changé. Vérifiez l’itinéraire et relancez le calcul.',
            'price_limit' => 'Vérifiez les montants en centimes et le plafond total autorisé.',
            'no_route' => 'Aucun itinéraire routier trouvé. Aucun trajet à vol d’oiseau n’a été substitué.',
            'rate_limit' => 'Le service est temporairement limité. Réessayez plus tard.',
            default => 'Le service routier est indisponible. Les horaires et prix manuels ne changent pas.',
        };
    }
}
