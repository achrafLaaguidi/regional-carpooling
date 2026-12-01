<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Trip;
use App\Enum\TripStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractDomainCrudController<Trip> */
#[IsGranted('ROLE_ADMIN')]
final class TripCrudController extends AbstractDomainCrudController
{
    protected const SINGULAR = 'Trajet';
    protected const PLURAL = 'Trajets';
    protected const SEARCH = ['id', 'driver.lastName', 'vehicle.brand'];
    protected const EAGER = ['driver', 'vehicle'];

    public static function getEntityFqcn(): string
    {
        return Trip::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('driver', 'Conducteur');
        yield AssociationField::new('vehicle', 'Véhicule');
        yield self::status(TripStatus::class);
        yield IntegerField::new('seatCapacity', 'Capacité offerte');
        yield DateTimeField::new('createdAt', 'Création');
        yield DateTimeField::new('itineraryLockedAt', 'Verrouillé le');
        yield DateTimeField::new('publishedAt', 'Publication')->onlyOnDetail();
        yield DateTimeField::new('completedAt', 'Fin')->onlyOnDetail();
        yield DateTimeField::new('cancelledAt', 'Annulation')->onlyOnDetail();
        yield Field::new('stops', 'Itinéraire')->setTemplatePath('admin/_itinerary.html.twig')->onlyOnDetail();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(self::statusFilter(TripStatus::class))
            ->add(EntityFilter::new('driver', 'Conducteur'))
            ->add(EntityFilter::new('vehicle', 'Véhicule'))
            ->add(DateTimeFilter::new('createdAt', 'Création'));
    }

    public function configureActions(Actions $actions): Actions
    {
        parent::configureActions($actions);
        $this->createLink($actions, 'admin_manage_trip_new', 'Créer un brouillon');
        $this->entityLink($actions, 'draft', 'admin_manage_trip', 'Modifier la capacité', static fn (Trip $trip) => $trip->getStatus() === TripStatus::DRAFT && $trip->getItineraryLockedAt() === null);
        $this->entityLink($actions, 'draft_stop', 'admin_manage_stop_new', 'Ajouter une étape', static fn (Trip $trip) => $trip->getStatus() === TripStatus::DRAFT && $trip->getItineraryLockedAt() === null);
        $this->entityLink($actions, 'draft_segment', 'admin_manage_segment_new', 'Ajouter un segment', static fn (Trip $trip) => $trip->getStatus() === TripStatus::DRAFT && $trip->getItineraryLockedAt() === null);

        return $actions;
    }
}
