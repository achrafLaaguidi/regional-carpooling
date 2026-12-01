<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\TripStop;
use App\Enum\TripStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractDomainCrudController<TripStop> */
#[IsGranted('ROLE_ADMIN')]
final class TripStopCrudController extends AbstractDomainCrudController
{
    protected const SINGULAR = 'Étape';
    protected const PLURAL = 'Étapes';
    protected const SEARCH = ['city.name', 'trip.id'];
    protected const EAGER = ['trip', 'city'];

    public static function getEntityFqcn(): string
    {
        return TripStop::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('trip', 'Trajet');
        yield AssociationField::new('city', 'Ville');
        yield IntegerField::new('position', 'Position (depuis zéro)');
        yield DateTimeField::new('scheduledArrivalAt', 'Arrivée prévue');
        yield DateTimeField::new('scheduledDepartureAt', 'Départ prévu');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('trip', 'Trajet'))
            ->add(EntityFilter::new('city', 'Ville'));
    }

    public function configureActions(Actions $actions): Actions
    {
        parent::configureActions($actions);
        $this->entityLink($actions, 'draft_edit', 'admin_manage_stop', 'Modifier les horaires', static function (TripStop $entity): bool {
            $trip = $entity->getTrip();
            return $trip->getStatus() === TripStatus::DRAFT && $trip->getItineraryLockedAt() === null;
        });

        return $actions;
    }
}
