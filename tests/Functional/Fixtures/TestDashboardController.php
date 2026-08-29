<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional\Fixtures;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use JeanSebastienChristophe\CalendarBundle\Admin\EventCrudController;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use Symfony\Component\HttpFoundation\Response;

/**
 * The dashboard an application writes when following the README's EasyAdmin
 * section — nothing more than the documented three lines.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class TestDashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return parent::index();
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('Test admin');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Dashboard', 'fa fa-home');
        yield MenuItem::linkToCrud('Events', 'fa fa-calendar', Event::class)
            ->setController(EventCrudController::class);
    }
}
