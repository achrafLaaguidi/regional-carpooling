<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Vehicle;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractDomainCrudController<Vehicle> */
#[IsGranted('ROLE_ADMIN')]
final class VehicleCrudController extends AbstractDomainCrudController
{
    protected const SINGULAR = 'Véhicule';
    protected const PLURAL = 'Véhicules';
    protected const SEARCH = ['brand', 'model', 'registrationNumber', 'owner.lastName'];
    protected const EAGER = ['owner'];

    public static function getEntityFqcn(): string
    {
        return Vehicle::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('owner', 'Propriétaire');
        yield TextField::new('brand', 'Marque');
        yield TextField::new('model', 'Modèle');
        yield TextField::new('color', 'Couleur');
        yield TextField::new('registrationNumber', 'Immatriculation')->onlyOnDetail();
        yield IntegerField::new('passengerCapacity', 'Places hors conducteur');
        yield DateTimeField::new('createdAt', 'Création');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('owner', 'Propriétaire'));
    }

    public function configureActions(Actions $actions): Actions
    {
        parent::configureActions($actions);
        $this->createLink($actions, 'admin_manage_vehicle_new', 'Ajouter un véhicule');
        $this->entityLink($actions, 'safe_edit', 'admin_manage_vehicle', 'Modifier');
        $this->entityLink($actions, 'remove', 'admin_remove_vehicle_confirm', 'Supprimer');

        return $actions;
    }
}
