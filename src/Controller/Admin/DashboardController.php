<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\{Booking, City, Review, Trip, User, Vehicle};
use App\Enum\{BookingStatus, TripStatus};
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\{Assets, Dashboard, MenuItem, UserMenu};
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin_dashboard')]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function index(): Response
    {
        $trips = $this->em->getRepository(Trip::class);
        return $this->render('admin/dashboard.html.twig', [
            'metrics' => [
                'Utilisateurs' => $this->em->getRepository(User::class)->count([]),
                'Véhicules' => $this->em->getRepository(Vehicle::class)->count([]),
                'Villes' => $this->em->getRepository(City::class)->count([]),
                'Trajets' => $trips->count([]),
                'Trajets publiés' => $trips->count(['status' => TripStatus::PUBLISHED->value]),
                'Réservations confirmées' => $this->em->getRepository(Booking::class)->count(['status' => BookingStatus::CONFIRMED->value]),
                'Trajets terminés' => $trips->count(['status' => TripStatus::COMPLETED->value]),
                'Avis' => $this->em->getRepository(Review::class)->count([]),
            ],
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('Covoiturage Régional — Administration');
    }

    public function configureAssets(): Assets
    {
        return Assets::new()->addCssFile('styles/admin.css');
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        return UserMenu::new()->setName($user instanceof User ? (string) $user : 'Administration')
            ->displayUserName()->disableLogoutLink()
            ->setMenuItems([MenuItem::linkToRoute('Déconnexion', 'fa fa-sign-out', 'admin_logout_confirm')]);
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::section('Vue d’ensemble');
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-home');
        yield MenuItem::section('Utilisateurs et véhicules');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-users');
        yield MenuItem::linkTo(VehicleCrudController::class, 'Véhicules', 'fa fa-car');
        yield MenuItem::section('Référentiel');
        yield MenuItem::linkTo(CityCrudController::class, 'Villes', 'fa fa-city');
        yield MenuItem::section('Gestion des trajets');
        yield MenuItem::linkTo(TripCrudController::class, 'Trajets', 'fa fa-route');
        yield MenuItem::linkTo(TripStopCrudController::class, 'Étapes', 'fa fa-map-marker');
        yield MenuItem::linkTo(TripSegmentCrudController::class, 'Segments', 'fa fa-road');
        yield MenuItem::section('Réservations et paiements');
        yield MenuItem::linkTo(BookingCrudController::class, 'Réservations', 'fa fa-ticket');
        yield MenuItem::linkTo(PaymentCrudController::class, 'Paiements simulés', 'fa fa-wallet');
        yield MenuItem::section('Qualité de service');
        yield MenuItem::linkTo(ReviewCrudController::class, 'Avis', 'fa fa-star');
        yield MenuItem::section('Application');
        yield MenuItem::linkToRoute('Retour à l’accueil', 'fa fa-arrow-left', 'app_home');
        yield MenuItem::linkToRoute('Déconnexion', 'fa fa-sign-out', 'admin_logout_confirm');
    }
}
