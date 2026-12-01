<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\TariffType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Tariff rules are part of the business policy (BR-08, BR-09): shown, changed through fixtures/migrations.
 *
 * @extends ReadOnlyCrudController<TariffType>
 */
final class TariffTypeCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return TariffType::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Tarif')->setEntityLabelInPlural('Tarifs');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('code', 'Code');
        yield TextField::new('label', 'Libellé');
        yield ArrayField::new('allowedRoles', 'Rôles autorisés');
        yield IntegerField::new('minQuantity', 'Quantité minimale');
    }
}
