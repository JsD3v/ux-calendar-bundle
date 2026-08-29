<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use JeanSebastienChristophe\CalendarBundle\Admin\EventCrudController;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The CRUD controller only enforces the calendar attributes when
 * `calendar.security` is on: enabled unconditionally they would match no voter
 * and the access decision manager would deny every action, locking an
 * application out of its own admin.
 */
class EventCrudControllerTest extends TestCase
{
    /**
     * getEntityFqcn() is static, so the value set by one test would leak into
     * the next one. Reset it around every test.
     */
    protected function setUp(): void
    {
        $this->resetEntityFqcn();
    }

    protected function tearDown(): void
    {
        $this->resetEntityFqcn();
    }

    private function resetEntityFqcn(): void
    {
        $property = new \ReflectionProperty(EventCrudController::class, 'entityFqcn');
        $property->setValue(null, null);
    }

    /**
     * The action set EasyAdmin really hands to configureActions().
     *
     * Starting from an empty `Actions::new()` would be a fiction: the default
     * index carries NEW, EDIT and DELETE but no DETAIL, and that gap is exactly
     * what a reorder referencing DETAIL used to crash on.
     *
     * @see \EasyCorp\Bundle\EasyAdminBundle\Factory\ActionFactory
     */
    private function defaultActions(): Actions
    {
        return (new class extends AbstractDashboardController {})->configureActions();
    }

    private function controller(?bool $securityEnabled = true): EventCrudController
    {
        $container = new Container();

        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/events');
        $container->set('router', $router);

        // null models an application that never registered the parameter.
        if ($securityEnabled !== null) {
            $container->set('parameter_bag', new ParameterBag([
                'calendar.security.enabled' => $securityEnabled,
            ]));
        }

        $controller = new EventCrudController();
        $controller->setContainer($container);

        return $controller;
    }

    // --- Entity class -------------------------------------------------------

    public function testItManagesTheBundleEntityByDefault(): void
    {
        $this->assertSame(Event::class, EventCrudController::getEntityFqcn());
    }

    public function testItFollowsTheConfiguredEventClass(): void
    {
        EventCrudController::setEntityFqcn('App\Entity\MyEvent');

        $this->assertSame('App\Entity\MyEvent', EventCrudController::getEntityFqcn());
    }

    // --- Fields -------------------------------------------------------------

    public function testItExposesEveryFieldOfTheCalendarContract(): void
    {
        $properties = [];

        foreach ($this->controller()->configureFields(Crud::PAGE_INDEX) as $field) {
            $properties[] = $field->getAsDto()->getProperty();
        }

        $this->assertSame(
            ['id', 'title', 'startDate', 'endDate', 'allDay', 'description', 'color', 'createdAt', 'updatedAt'],
            $properties
        );
    }

    // --- Filters ------------------------------------------------------------

    public function testItFiltersOnTheCalendarColumns(): void
    {
        $filters = $this->controller()->configureFilters(Filters::new());

        $this->assertSame(
            ['title', 'startDate', 'endDate', 'allDay'],
            array_keys($filters->getAsDto()->all())
        );
    }

    // --- Actions ------------------------------------------------------------

    public function testTheCalendarActionIsAddedToTheIndex(): void
    {
        $actions = $this->controller(securityEnabled: false)
            ->configureActions($this->defaultActions())
            ->getAsDto(Crud::PAGE_INDEX);

        $this->assertArrayHasKey('viewInCalendar', $actions->getActions()->all());
    }

    /**
     * Regression: configureActions() reorders the index as
     * [DETAIL, EDIT, viewInCalendar, DELETE], but EasyAdmin's default index has
     * no DETAIL action. Reordering an absent action throws, so the admin index
     * died before rendering — the controller has to add DETAIL itself.
     */
    public function testTheIndexIsOrderedWithoutCrashingOnAnAbsentAction(): void
    {
        $actions = $this->controller(securityEnabled: false)
            ->configureActions($this->defaultActions())
            ->getAsDto(Crud::PAGE_INDEX);

        $this->assertSame(
            [Action::DETAIL, Action::EDIT, 'viewInCalendar', Action::DELETE, Action::BATCH_DELETE, Action::NEW],
            array_keys($actions->getActions()->all()),
            'the reordered actions come first, the untouched ones keep their place'
        );
    }

    public function testNoPermissionIsRequiredWhileSecurityIsDisabled(): void
    {
        $actions = $this->controller(securityEnabled: false)
            ->configureActions($this->defaultActions())
            ->getAsDto(Crud::PAGE_INDEX);

        $this->assertSame(
            [],
            $actions->getActionPermissions(),
            'the attributes would match no voter and every action would be denied'
        );
    }

    public function testEnablingSecurityAppliesTheCalendarAttributes(): void
    {
        $actions = $this->controller(securityEnabled: true)
            ->configureActions($this->defaultActions())
            ->getAsDto(Crud::PAGE_INDEX);

        $this->assertSame([
            Action::INDEX => CalendarPermissions::VIEW,
            Action::DETAIL => CalendarPermissions::VIEW,
            Action::NEW => CalendarPermissions::CREATE,
            Action::EDIT => CalendarPermissions::EDIT,
            Action::DELETE => CalendarPermissions::DELETE,
        ], $actions->getActionPermissions());
    }

    /**
     * An application that never declared the parameter must degrade to the
     * permissive behaviour, not crash the admin.
     */
    public function testAMissingParameterBagLeavesTheAdminPermissive(): void
    {
        $actions = $this->controller(securityEnabled: null)
            ->configureActions($this->defaultActions())
            ->getAsDto(Crud::PAGE_INDEX);

        $this->assertSame([], $actions->getActionPermissions());
    }

    // --- Crud ---------------------------------------------------------------

    public function testTheEntityPermissionIsSetOnlyWhenSecurityIsEnabled(): void
    {
        $enabled = $this->controller(securityEnabled: true)->configureCrud(Crud::new())->getAsDto();
        $disabled = $this->controller(securityEnabled: false)->configureCrud(Crud::new())->getAsDto();

        $this->assertSame(CalendarPermissions::VIEW, $enabled->getEntityPermission());
        $this->assertNull($disabled->getEntityPermission());
    }

    public function testTheIndexIsSortedByStartDateDescending(): void
    {
        $crud = $this->controller(securityEnabled: false)->configureCrud(Crud::new())->getAsDto();

        $this->assertSame(['startDate' => 'DESC'], $crud->getDefaultSort());
        $this->assertSame(['title', 'description'], $crud->getSearchFields());
    }
}
