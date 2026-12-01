<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Enum\Channel;
use App\Enum\OrderStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * @extends ReadOnlyCrudController<Order>
 */
final class OrderCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Commande')
            ->setEntityLabelInPlural('Commandes')
            ->setSearchFields(['reference', 'customer.email', 'customer.lastName'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('status')->add('channel')->add('createdAt');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('reference', 'Référence');
        yield DateTimeField::new('createdAt', 'Date')->setFormat('dd/MM/yyyy HH:mm');
        yield ChoiceField::new('channel', 'Canal')->setChoices(['En ligne' => Channel::Online, 'Guichet' => Channel::BoxOffice]);
        yield ChoiceField::new('status', 'Statut')
            ->setChoices(array_combine(array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases()), OrderStatus::cases()))
            ->renderAsBadges([OrderStatus::Paid->value => 'success', OrderStatus::Refunded->value => 'danger', OrderStatus::PartiallyRefunded->value => 'warning']);
        yield AssociationField::new('customer', 'Client');
        yield AssociationField::new('seller', 'Vendeur')->hideOnIndex();
        yield MoneyField::new('totalInCents', 'Total')->setCurrency('MAD')->setStoredAsCents();
        yield AssociationField::new('tickets', 'Billets')->onlyOnIndex();
    }
}
