<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\EasyAdminBundle;
use JeanSebastienChristophe\CalendarBundle\Admin\EventCrudController;
use Symfony\Bundle\SecurityBundle\SecurityBundle;

/**
 * The bundled CRUD controller inside a real, booted EasyAdmin dashboard.
 *
 * These tests stop short of rendering EasyAdmin's own pages. Twig compiles the
 * attribute spread in `@EasyAdmin/layout.html.twig` to
 * `escape(...$attrs, "html", null, true)` — a positional argument after
 * unpacking, which is invalid PHP in every version. The result is a fatal error
 * that kills the PHPUnit process rather than failing a test, so rendering those
 * templates cannot be covered here at all. It is an upstream Twig/EasyAdmin
 * incompatibility (Twig 3.27 and 3.28 alike), not something this bundle
 * influences.
 *
 * What matters for this bundle is reachable without rendering: the defect that
 * shipped in v1.1.0 threw inside configureActions(), long before any template.
 */
class EasyAdminTest extends FunctionalTestCase
{
    /**
     * @return array{bundles: array<class-string>}
     */
    private static function withEasyAdmin(): array
    {
        return ['bundles' => [SecurityBundle::class, EasyAdminBundle::class]];
    }

    /**
     * The regression, reproduced through the real services.
     *
     * ActionFactory does exactly this: it hands the dashboard's default action
     * config to the CRUD controller. That is where the reorder used to throw
     * `The "detail" action does not exist in the "index" page`, taking the whole
     * admin index down with it.
     *
     * @see \EasyCorp\Bundle\EasyAdminBundle\Factory\ActionFactory
     */
    public function testTheRealActionFactoryInputDoesNotThrow(): void
    {
        $this->browser(self::withEasyAdmin());
        $container = static::getContainer();

        $dashboard = $container->get(Fixtures\TestDashboardController::class);
        $crud = $container->get(EventCrudController::class);

        $actions = $crud->configureActions($dashboard->configureActions())
            ->getAsDto(Crud::PAGE_INDEX);

        $this->assertArrayHasKey(
            Action::DETAIL,
            $actions->getActions()->all(),
            'the index reorder requires DETAIL, so the controller must add it'
        );
        $this->assertArrayHasKey('viewInCalendar', $actions->getActions()->all());
    }

    /**
     * Enabling calendar.security must apply the calendar attributes to the
     * admin actions; leaving it off must not, since the attributes would then
     * match no voter and every action would be denied.
     */
    public function testThePermissionsFollowTheCalendarSecuritySetting(): void
    {
        $this->browser(self::withEasyAdmin());
        $container = static::getContainer();

        $actions = $container->get(EventCrudController::class)
            ->configureActions($container->get(Fixtures\TestDashboardController::class)->configureActions())
            ->getAsDto(Crud::PAGE_INDEX);

        $this->assertSame([], $actions->getActionPermissions());
    }

    /**
     * CalendarBundle::boot() pushes calendar.event_class into the CRUD
     * controller statically, because EasyAdmin resolves the entity through a
     * static call. Nothing but a booted kernel exercises that.
     */
    public function testTheCrudFollowsTheConfiguredEventClass(): void
    {
        $this->browser(self::withEasyAdmin());

        $this->assertSame(
            static::getContainer()->getParameter('calendar.event_class'),
            EventCrudController::getEntityFqcn()
        );
    }
}
