<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Payment;
use App\Enum\PaymentStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractDomainCrudController<Payment> */
#[IsGranted('ROLE_ADMIN')]
final class PaymentCrudController extends AbstractDomainCrudController
{
    protected const SINGULAR = 'Paiement simulé';
    protected const PLURAL = 'Paiements simulés';
    protected const SEARCH = ['simulatedReference', 'booking.reference'];
    protected const EAGER = ['booking'];

    public static function getEntityFqcn(): string
    {
        return Payment::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield TextField::new('simulatedReference', 'Référence simulée');
        yield AssociationField::new('booking', 'Réservation');
        yield self::money('amountCents', 'Montant simulé');
        yield self::money('refundedAmountCents', 'Remboursé (simulé)');
        yield self::status(PaymentStatus::class);
        yield DateTimeField::new('paidAt', 'Payé le');
        yield DateTimeField::new('refundedAt', 'Remboursé le');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(self::statusFilter(PaymentStatus::class))
            ->add(EntityFilter::new('booking', 'Réservation'))
            ->add(DateTimeFilter::new('paidAt', 'Date de paiement'))
            ->add(DateTimeFilter::new('refundedAt', 'Date de remboursement'));
    }
}
