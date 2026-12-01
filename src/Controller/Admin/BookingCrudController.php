<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Booking;
use App\Enum\BookingStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractDomainCrudController<Booking> */
#[IsGranted('ROLE_ADMIN')]
final class BookingCrudController extends AbstractDomainCrudController
{
    protected const SINGULAR = 'Réservation';
    protected const PLURAL = 'Réservations';
    protected const SEARCH = ['reference', 'passenger.lastName'];
    protected const EAGER = ['trip', 'passenger', 'boardingStop', 'alightingStop'];

    public static function getEntityFqcn(): string
    {
        return Booking::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield TextField::new('reference', 'Référence');
        yield AssociationField::new('passenger', 'Passager');
        yield AssociationField::new('trip', 'Trajet');
        yield AssociationField::new('trip.driver', 'Conducteur')->onlyOnDetail();
        yield AssociationField::new('boardingStop', 'Embarquement');
        yield AssociationField::new('alightingStop', 'Descente');
        yield IntegerField::new('seatCount', 'Places');
        yield self::money('totalPriceCents', 'Prix total');
        yield self::money('unitPriceCents', 'Prix unitaire')->onlyOnDetail();
        yield self::status(BookingStatus::class);
        yield DateTimeField::new('createdAt', 'Création');
        yield DateTimeField::new('confirmedAt', 'Confirmée le')->onlyOnDetail();
        yield DateTimeField::new('completedAt', 'Terminée le')->onlyOnDetail();
        yield DateTimeField::new('cancelledAt', 'Annulée le')->onlyOnDetail();
        yield TextareaField::new('cancellationReason', 'Motif d’annulation')->onlyOnDetail();
        yield Field::new('reference', 'Paiement simulé')->setTemplatePath('admin/_booking_payment.html.twig')->onlyOnDetail();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(self::statusFilter(BookingStatus::class))
            ->add(EntityFilter::new('passenger', 'Passager'))
            ->add(EntityFilter::new('trip', 'Trajet'))
            ->add(DateTimeFilter::new('createdAt', 'Création'));
    }
}
