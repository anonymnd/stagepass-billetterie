<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Venue;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * @extends ReadOnlyCrudController<Venue>
 */
final class VenueCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Venue::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Salle')->setEntityLabelInPlural('Salles');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'Nom');
        yield TextField::new('address', 'Adresse');
        yield IntegerField::new('capacity', 'Capacité (places assises)');
        yield AssociationField::new('layouts', 'Configurations');
    }
}
