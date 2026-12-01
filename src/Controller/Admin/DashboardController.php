<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Back office (level 1): manage the main objects. Access limited to administrators,
 * both here and in security.yaml (defence in depth).
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('StagePass · Administration')
            ->setLocales(['fr']);
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-home');

        yield MenuItem::section('Programme');
        yield MenuItem::linkTo(EventCrudController::class, 'Événements', 'fa fa-masks-theater');
        yield MenuItem::linkTo(PerformanceCrudController::class, 'Représentations', 'fa fa-calendar');
        yield MenuItem::linkTo(TariffTypeCrudController::class, 'Tarifs', 'fa fa-tags');

        yield MenuItem::section('Salle');
        yield MenuItem::linkTo(VenueCrudController::class, 'Salle', 'fa fa-building');
        yield MenuItem::linkTo(SeatingLayoutCrudController::class, 'Configurations', 'fa fa-table-cells');

        yield MenuItem::section('Ventes');
        yield MenuItem::linkTo(OrderCrudController::class, 'Commandes', 'fa fa-receipt');

        yield MenuItem::section('Comptes');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-users');

        yield MenuItem::section();
        yield MenuItem::linkToRoute('Retour au site', 'fa fa-arrow-left', 'app_home');
    }
}
