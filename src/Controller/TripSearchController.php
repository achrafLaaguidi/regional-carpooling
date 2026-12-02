<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\TripSearchType;
use App\Repository\ReviewReadRepository;
use App\Service\TripSearch;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class TripSearchController extends AbstractController
{
    #[Route('/trajets', name: 'app_trip_search', methods: ['GET'])]
    public function __invoke(Request $request, TripSearch $search, ReviewReadRepository $reviews): Response
    {
        $form = $this->createForm(TripSearchType::class, options: ['action' => $this->generateUrl('app_trip_search')])->handleRequest($request);
        $results = null;
        $seats = 1;
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            if ($data['origin']->getId() === $data['destination']->getId()) {
                $form->get('destination')->addError(new FormError('Choisissez deux villes différentes.'));
            } else {
                $after = $request->query->getString('after');
                $id = $request->query->getInt('afterId');
                $parsed = $id > 0 && preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $after)
                    ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $after) : false;
                $cursor = $parsed !== false && $parsed->format('Y-m-d H:i:s') === $after ? [$after, $id] : null;
                $seats = $data['seats'] ?? 1;
                $results = $search->search($data['origin']->getId(), $data['destination']->getId(), $data['date'], $seats, $cursor);
            }
        }

        $drivers = array_map(static fn (array $item): int => $item['trip']->getDriver()->getId(), $results['items'] ?? []);

        return $this->render('trip/search.html.twig', [
            'form' => $form, 'results' => $results, 'quantity' => $seats, 'ratings' => $reviews->summaries($drivers),
        ]);
    }
}
