<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\SeatingLayout;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * @extends ReadOnlyCrudController<SeatingLayout>
 */
final class SeatingLayoutCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return SeatingLayout::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Configuration de salle')->setEntityLabelInPlural('Configurations de salle');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'Nom');
        yield AssociationField::new('venue', 'Salle');
        yield IntegerField::new('capacity', 'Capacité totale');
        yield AssociationField::new('zones', 'Zones');
        yield TextareaField::new('description', 'Description')->hideOnIndex();
    }
}
