<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\TripSegment;
use App\Enum\TripStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractDomainCrudController<TripSegment> */
#[IsGranted('ROLE_ADMIN')]
final class TripSegmentCrudController extends AbstractDomainCrudController
{
    protected const SINGULAR = 'Segment';
    protected const PLURAL = 'Segments';
    protected const SEARCH = ['trip.id'];
    protected const EAGER = ['trip', 'fromStop', 'toStop'];

    public static function getEntityFqcn(): string
    {
        return TripSegment::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('trip', 'Trajet');
        yield AssociationField::new('fromStop', 'Étape de départ');
        yield AssociationField::new('toStop', 'Étape d’arrivée');
        yield self::money('priceCents', 'Prix');
        yield IntegerField::new('distanceMeters', 'Distance (m)');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('trip', 'Trajet'));
    }

    public function configureActions(Actions $actions): Actions
    {
        parent::configureActions($actions);
        $this->entityLink($actions, 'draft_edit', 'admin_manage_segment', 'Modifier le tarif', static function (TripSegment $entity): bool {
            $trip = $entity->getTrip();
            return $trip->getStatus() === TripStatus::DRAFT && $trip->getItineraryLockedAt() === null;
        });

        return $actions;
    }
}
