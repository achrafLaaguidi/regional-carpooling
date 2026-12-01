<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\City;
use App\Geo\{CityGeocoding, MapFailure};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class CityGeocodingController extends AbstractController
{
    #[Route('/admin/ville/{id<\d+>}/geocoder', name: 'admin_city_geocode', methods: ['GET', 'POST'])]
    public function __invoke(City $city, Request $request, CityGeocoding $geocoding): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->render('admin/geocode.html.twig', ['city' => $city, 'error' => null]);
        }
        if (!$this->isCsrfTokenValid('city_geocode_'.$city->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de formulaire invalide.');
        }
        try {
            $updated = $geocoding->fillMissing($city);

            return $this->render('admin/geocode.html.twig', [
                'city' => $city, 'error' => null,
                'message' => $updated ? 'Coordonnées enregistrées.' : 'Aucune modification : la ville possède des coordonnées ou a changé.',
            ]);
        } catch (MapFailure $failure) {
            return $this->render('admin/geocode.html.twig', [
                'city' => $city, 'error' => match ($failure->reason) {
                    'ambiguous' => 'Plusieurs résultats correspondent. Renseignez les coordonnées manuellement.',
                    'not_found' => 'Aucune ville marocaine correspondante.',
                    'rate_limit' => 'Le service limite les recherches. Réessayez plus tard.',
                    default => 'Le service de géocodage est indisponible.',
                },
            ], new Response(status: $failure->reason === 'rate_limit' ? 429 : 422));
        }
    }
}
