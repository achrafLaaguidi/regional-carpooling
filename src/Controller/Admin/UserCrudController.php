<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractDomainCrudController<User> */
#[IsGranted('ROLE_ADMIN')]
final class UserCrudController extends AbstractDomainCrudController
{
    protected const SINGULAR = 'Utilisateur';
    protected const PLURAL = 'Utilisateurs';
    protected const SEARCH = ['firstName', 'lastName', 'email'];
    protected const EAGER = [];

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield TextField::new('firstName', 'Prénom');
        yield TextField::new('lastName', 'Nom');
        yield EmailField::new('email', 'Adresse e-mail');
        yield ArrayField::new('roles', 'Rôles');
        yield DateTimeField::new('createdAt', 'Création');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(DateTimeFilter::new('createdAt', 'Création'));
    }

    public function configureActions(Actions $actions): Actions
    {
        parent::configureActions($actions);
        $this->entityLink($actions, 'safe_edit', 'admin_manage_user', 'Modifier le profil');

        return $actions;
    }
}
