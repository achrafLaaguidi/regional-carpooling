<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\City;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractDomainCrudController<City> */
#[IsGranted('ROLE_ADMIN')]
final class CityCrudController extends AbstractDomainCrudController
{
    protected const SINGULAR = 'Ville';
    protected const PLURAL = 'Villes';
    protected const SEARCH = ['name', 'slug'];
    protected const EAGER = [];

    public static function getEntityFqcn(): string
    {
        return City::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield TextField::new('name', 'Nom');
        yield TextField::new('slug', 'Slug');
        yield TextField::new('latitude', 'Latitude');
        yield TextField::new('longitude', 'Longitude');
    }

    public function configureActions(Actions $actions): Actions
    {
        parent::configureActions($actions);
        $this->createLink($actions, 'admin_manage_city_new', 'Ajouter une ville');
        $this->entityLink($actions, 'geocode_missing', 'admin_city_geocode', 'Géocoder les coordonnées manquantes', static fn (City $city): bool => $city->getLatitude() === null);
        $this->entityLink($actions, 'safe_edit', 'admin_manage_city', 'Modifier');
        $this->entityLink($actions, 'remove', 'admin_remove_city_confirm', 'Supprimer');

        return $actions;
    }
}
