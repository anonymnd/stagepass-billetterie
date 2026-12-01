<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Performance;
use App\Entity\User;
use App\Enum\PerformanceStatus;
use App\Service\PerformancePublisher;
use App\Service\Sales\PerformanceCancellationService;
use DomainException;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Performances are listed and acted upon here (publish, cancel). Their state only changes through
 * domain methods, never by editing fields, so edition and deletion are disabled.
 *
 * @extends AbstractCrudController<Performance>
 */
final class PerformanceCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly PerformancePublisher $publisher,
        private readonly PerformanceCancellationService $cancellation,
        private readonly AdminUrlGenerator $urls,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Performance::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Représentation')
            ->setEntityLabelInPlural('Représentations')
            ->setDefaultSort(['startsAt' => 'ASC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $publish = Action::new('publish', 'Publier', 'fa fa-bullhorn')
            ->linkToCrudAction('publish')
            ->displayIf(static fn (Performance $p): bool => PerformanceStatus::Draft === $p->getStatus());

        $cancel = Action::new('cancelPerformance', 'Annuler et rembourser', 'fa fa-ban')
            ->linkToCrudAction('cancelPerformance')
            ->addCssClass('text-danger')
            ->displayIf(static fn (Performance $p): bool => !$p->getStatus()->isFinal());

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $publish)
            ->add(Crud::PAGE_DETAIL, $publish)
            ->add(Crud::PAGE_DETAIL, $cancel);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('event')->add('status')->add('startsAt');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('event', 'Événement');
        yield DateTimeField::new('startsAt', 'Date')->setFormat('dd/MM/yyyy HH:mm');
        yield AssociationField::new('layout', 'Configuration');
        yield ChoiceField::new('status', 'Statut')->setChoices(array_combine(
            array_map(static fn (PerformanceStatus $s): string => $s->value, PerformanceStatus::cases()),
            PerformanceStatus::cases(),
        ))->renderAsBadges([
            PerformanceStatus::OnSale->value => 'success',
            PerformanceStatus::Draft->value => 'secondary',
            PerformanceStatus::Cancelled->value => 'danger',
            PerformanceStatus::SoldOut->value => 'warning',
        ]);
        yield DateTimeField::new('salesOpenAt', 'Ouverture des ventes')->hideOnIndex();
        yield DateTimeField::new('salesCloseAt', 'Fermeture des ventes')->hideOnIndex();
        yield TextField::new('cancellationReason', 'Motif d\'annulation')->hideOnIndex();
    }

    /**
     * @param AdminContext<Performance> $context
     */
    public function publish(AdminContext $context): RedirectResponse
    {
        $performance = $this->performance($context);

        try {
            $seats = $this->publisher->publish($performance);
            $this->addFlash('success', \sprintf('Représentation publiée : %d places mises en vente.', $seats));
        } catch (DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->backToDetail($performance);
    }

    /**
     * @param AdminContext<Performance> $context
     */
    public function cancelPerformance(AdminContext $context): RedirectResponse
    {
        $performance = $this->performance($context);
        /** @var User $admin */
        $admin = $this->getUser();

        $report = $this->cancellation->cancel($performance, $admin, 'Annulée par l\'administration');

        $this->addFlash(
            $report->isComplete() ? 'success' : 'warning',
            \sprintf(
                'Représentation annulée. %d commande(s) remboursée(s), %s MAD.%s',
                $report->refundedOrders,
                number_format($report->refundedInCents / 100, 2, ',', ' '),
                $report->isComplete() ? '' : ' Échecs à relancer : '.implode(', ', $report->failedOrders),
            ),
        );

        return $this->backToDetail($performance);
    }

    /**
     * @param AdminContext<Performance> $context
     */
    private function performance(AdminContext $context): Performance
    {
        $performance = $context->getEntity()->getInstance();
        if (!$performance instanceof Performance) {
            throw $this->createNotFoundException();
        }

        return $performance;
    }

    private function backToDetail(Performance $performance): RedirectResponse
    {
        return $this->redirect($this->urls->setController(self::class)->setAction(Action::DETAIL)->setEntityId($performance->getId())->generateUrl());
    }
}
