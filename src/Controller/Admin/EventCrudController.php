<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Event;
use App\Enum\EventCategory;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use Symfony\Component\Form\Extension\Core\Type\EnumType;

/**
 * @extends AbstractCrudController<Event>
 */
final class EventCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Event::class;
    }

    public function createEntity(string $entityFqcn): Event
    {
        // The form fills in the real values; the constructor only needs valid defaults.
        return new Event('', EventCategory::Concert, '', 90);
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Événement')
            ->setEntityLabelInPlural('Événements')
            ->setSearchFields(['title'])
            ->setDefaultSort(['title' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('title', 'Titre');
        yield ChoiceField::new('category', 'Catégorie')
            ->setChoices(array_combine(array_map(static fn (EventCategory $c): string => $c->label(), EventCategory::cases()), EventCategory::cases()))
            // Submit the enum's backed value ("THEATRE") rather than a list index.
            ->setFormType(EnumType::class)
            ->setFormTypeOptions(['class' => EventCategory::class, 'choice_label' => static fn (EventCategory $c): string => $c->label()]);
        yield IntegerField::new('durationMinutes', 'Durée (min)');
        yield TextareaField::new('description', 'Description')->hideOnIndex();
        yield UrlField::new('posterUrl', 'Affiche (URL)')->hideOnIndex();
    }
}
