<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\EasyAdminBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use JeanSebastienChristophe\CalendarBundle\Admin\EventCrudController;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The bundled CRUD controller inside a real EasyAdmin dashboard.
 *
 * This is the test that was missing when EventCrudController::configureActions()
 * reordered an action EasyAdmin's default index does not have: the unit tests
 * built their own action set and never reproduced the defaults, so the index
 * page threw in every application while the suite stayed green.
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
     * EasyAdmin resolves a dashboard FQCN to its route name through a cache
     * pool that its route loader fills while generating the admin routes. In a
     * browser that happens on the first request; here the URLs are built before
     * any request is made, so the route collection has to be loaded first.
     */
    /**
     * Twig compiles EasyAdmin's attribute spread as `escape(...$attrs, "html")`
     * — a positional argument after unpacking, which PHP 8.5 rejects at compile
     * time. It is an upstream Twig/PHP incompatibility (still present in
     * 3.28.0), not something this bundle can fix or work around, and it only
     * affects rendering EasyAdmin's own templates. CI runs PHP 8.4, where these
     * tests do run.
     */
    private function skipIfEasyAdminTemplatesCannotCompile(): void
    {
        if (\PHP_VERSION_ID >= 80500) {
            $this->markTestSkipped('Twig cannot compile EasyAdmin templates on PHP 8.5 (upstream).');
        }
    }

    private function browserWithAdmin(): KernelBrowser
    {
        $this->skipIfEasyAdminTemplatesCannotCompile();

        $client = $this->browser(self::withEasyAdmin());
        static::getContainer()->get('router')->getRouteCollection();

        return $client;
    }

    private function crudUrl(string $action): string
    {
        return static::getContainer()->get(AdminUrlGenerator::class)
            ->setDashboard(Fixtures\TestDashboardController::class)
            ->setController(EventCrudController::class)
            ->setAction($action)
            ->generateUrl();
    }

    /**
     * The regression, reproduced without rendering anything.
     *
     * ActionFactory does exactly this: it feeds the dashboard's default action
     * config to the CRUD controller. That is where the reorder used to throw
     * "The \"detail\" action does not exist in the \"index\" page" — before any
     * template was involved, which is why this test runs even where EasyAdmin's
     * templates cannot compile.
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

    public function testTheDashboardItselfResponds(): void
    {
        $this->skipIfEasyAdminTemplatesCannotCompile();
        $client = $this->browser(self::withEasyAdmin());

        $client->request('GET', '/admin');

        $this->assertResponseIsSuccessful();
    }

    /**
     * The regression. Before the fix this was a 500:
     * "The "detail" action does not exist in the "index" page".
     */
    public function testTheEventIndexRenders(): void
    {
        $client = $this->browserWithAdmin();
        $this->persistEvent(title: 'Réunion admin');

        $client->request('GET', $this->crudUrl('index'));

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Réunion admin', (string) $client->getResponse()->getContent());
    }

    public function testTheIndexOffersTheDetailAction(): void
    {
        $client = $this->browserWithAdmin();
        $this->persistEvent();

        $crawler = $client->request('GET', $this->crudUrl('index'));

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString(
            'crudAction=detail',
            $crawler->html(),
            'the reorder puts DETAIL first, so the index has to offer it'
        );
    }

    public function testTheCreationFormRenders(): void
    {
        $client = $this->browserWithAdmin();

        $client->request('GET', $this->crudUrl('new'));

        $this->assertResponseIsSuccessful();
    }

    public function testTheDetailPageRenders(): void
    {
        $client = $this->browserWithAdmin();
        $event = $this->persistEvent(title: 'Détail');

        $url = static::getContainer()->get(AdminUrlGenerator::class)
            ->setDashboard(Fixtures\TestDashboardController::class)
            ->setController(EventCrudController::class)
            ->setAction('detail')
            ->setEntityId($event->getId())
            ->generateUrl();

        $client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Détail', (string) $client->getResponse()->getContent());
    }

    /**
     * The CRUD controller follows calendar.event_class, which CalendarBundle
     * pushes into it statically at boot.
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
