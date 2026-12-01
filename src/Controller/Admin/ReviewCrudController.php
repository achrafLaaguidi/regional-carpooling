<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Review;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NumericFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractDomainCrudController<Review> */
#[IsGranted('ROLE_ADMIN')]
final class ReviewCrudController extends AbstractDomainCrudController
{
    protected const SINGULAR = 'Avis';
    protected const PLURAL = 'Avis';
    protected const SEARCH = ['booking.reference', 'author.lastName'];
    protected const EAGER = ['booking', 'author', 'recipient'];

    public static function getEntityFqcn(): string
    {
        return Review::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('booking', 'Réservation');
        yield AssociationField::new('author', 'Auteur');
        yield AssociationField::new('recipient', 'Destinataire');
        yield IntegerField::new('rating', 'Note')->formatValue(static fn (int $rating) => $rating.' / 5');
        yield TextareaField::new('comment', 'Commentaire')->onlyOnDetail();
        yield DateTimeField::new('createdAt', 'Création');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(NumericFilter::new('rating', 'Note'))
            ->add(EntityFilter::new('recipient', 'Destinataire'));
    }
}
