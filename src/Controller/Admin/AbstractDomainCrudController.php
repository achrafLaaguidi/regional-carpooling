<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\AdminPresentation;
use EasyCorp\Bundle\EasyAdminBundle\Collection\{FieldCollection, FilterCollection};
use EasyCorp\Bundle\EasyAdminBundle\Config\{Action, Actions, Crud};
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\{EntityDto, SearchDto};
use EasyCorp\Bundle\EasyAdminBundle\Field\{ChoiceField, IntegerField};
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\JsonResponse;

/** @template TEntity of object
 * @extends AbstractCrudController<TEntity>
 */
abstract class AbstractDomainCrudController extends AbstractCrudController
{
    protected const SINGULAR = '';
    protected const PLURAL = '';
    protected const SEARCH = [];
    protected const EAGER = [];

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular(static::SINGULAR)->setEntityLabelInPlural(static::PLURAL)
            ->setTimezone('Africa/Casablanca')->setDateTimeFormat('dd/MM/yyyy HH:mm')
            ->setPaginatorPageSize(20)->setDefaultSort(['id' => 'DESC'])->setSearchFields(static::SEARCH);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->setPermission(Action::INDEX, 'ROLE_ADMIN')->setPermission(Action::DETAIL, 'ROLE_ADMIN');
    }

    final public function autocomplete(AdminContext $context): JsonResponse
    {
        throw $this->createNotFoundException();
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $query = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        foreach (static::EAGER as $property) {
            $alias = 'view_'.$property;
            $query->leftJoin('entity.'.$property, $alias)->addSelect($alias);
        }

        return $query;
    }

    protected static function money(string $property, string $label): IntegerField
    {
        return IntegerField::new($property, $label)->formatValue(static fn (int $cents) => AdminPresentation::money($cents));
    }

    protected static function status(string $enum): ChoiceField
    {
        return ChoiceField::new('status', 'Statut')->setChoices(AdminPresentation::choices($enum))->renderAsBadges();
    }

    protected static function statusFilter(string $enum): ChoiceFilter
    {
        return ChoiceFilter::new('status', 'Statut')
            ->setChoices(array_map(static fn (\BackedEnum $case) => $case->value, AdminPresentation::choices($enum)));
    }

    protected function createLink(Actions $actions, string $route, string $label): void
    {
        $actions->add(Crud::PAGE_INDEX, Action::new('safe_create', $label)->createAsGlobalAction()->linkToRoute($route))
            ->setPermission('safe_create', 'ROLE_ADMIN');
    }

    protected function entityLink(Actions $actions, string $name, string $route, string $label, ?callable $visible = null): void
    {
        foreach ([Crud::PAGE_INDEX, Crud::PAGE_DETAIL] as $page) {
            $action = Action::new($name, $label)->linkToRoute($route, static fn (object $entity) => ['id' => $entity->getId()]);
            if ($visible !== null) {
                $action->displayIf($visible);
            }
            $actions->add($page, $action);
        }
        $actions->setPermission($name, 'ROLE_ADMIN');
    }
}
