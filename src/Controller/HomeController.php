<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\TripSearchType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('home/index.html.twig', [
            'form' => $this->createForm(TripSearchType::class, options: ['action' => $this->generateUrl('app_trip_search')]),
        ]);
    }
}
