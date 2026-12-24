<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use EasyCorp\Bundle\EasyAdminBundle\EasyAdminBundle;
use JeanSebastienChristophe\CalendarBundle\Admin\EventCrudController;
use JeanSebastienChristophe\CalendarBundle\CalendarBundle;
use JeanSebastienChristophe\CalendarBundle\Tests\Functional\Fixtures\RecordingHubClient;
use JeanSebastienChristophe\CalendarBundle\Tests\Functional\Fixtures\TestDashboardController;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\MercureBundle\MercureBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\Turbo\TurboBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * A real Symfony application, small enough to boot in a test but complete
 * enough that nothing is mocked: the router, Twig, Doctrine and AssetMapper
 * are the real ones, and the calendar routes come from the file the bundle
 * ships rather than from a copy maintained here.
 *
 * Each test decides what the application looks like by passing `$config` —
 * the calendar options, extra bundles — so a single kernel covers the
 * permissive default, the secured setup and the EasyAdmin integration.
 */
class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $calendarConfig
     * @param array<class-string>  $extraBundles
     */
    public function __construct(
        private readonly array $calendarConfig = [],
        private readonly array $extraBundles = [],
        private readonly bool $withApi = false,
        private readonly bool $withFeed = false,
        private readonly ?string $icalBody = null,
        string $environment = 'test',
    ) {
        // A distinct cache dir per configuration: two kernels with different
        // options must not share a compiled container.
        $this->configHash = substr(md5(serialize([$calendarConfig, $extraBundles, $withApi, $withFeed, $icalBody])), 0, 10);

        parent::__construct($environment, true);
    }

    private string $configHash;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new StimulusBundle();
        yield new TurboBundle();
        yield new CalendarBundle();

        foreach ($this->extraBundles as $bundle) {
            yield new $bundle();
        }
    }

    public function getProjectDir(): string
    {
        return __DIR__ . '/app';
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/calendar-bundle-tests/cache/' . $this->configHash;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/calendar-bundle-tests/log/' . $this->configHash;
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $container->loadFromExtension('framework', [
            'secret' => 'calendar-bundle-tests',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => ['enabled' => true],
            'router' => ['utf8' => true],
            'assets' => ['enabled' => true],
            'asset_mapper' => ['paths' => [__DIR__ . '/app/assets']],
        ]);

        $container->loadFromExtension('twig', [
            'default_path' => __DIR__ . '/app/templates',
            'strict_variables' => true,
        ]);

        $container->loadFromExtension('doctrine', [
            'dbal' => [
                'driver' => 'pdo_sqlite',
                'url' => 'sqlite:///:memory:',
            ],
            'orm' => [
                'controller_resolver' => ['auto_mapping' => false],
            ],
        ]);

        if (\in_array(SecurityBundle::class, $this->extraBundles, true)) {
            $container->loadFromExtension('security', [
                'password_hashers' => [
                    InMemoryUser::class => ['algorithm' => 'plaintext'],
                ],
                'providers' => [
                    'test_users' => [
                        'memory' => [
                            'users' => [
                                'user' => ['password' => 'pw', 'roles' => ['ROLE_USER']],
                                'manager' => ['password' => 'pw', 'roles' => ['ROLE_USER', 'ROLE_CALENDAR_MANAGER']],
                                'admin' => ['password' => 'pw', 'roles' => ['ROLE_ADMIN']],
                            ],
                        ],
                    ],
                ],
                'firewalls' => [
                    'main' => [
                        'provider' => 'test_users',
                        'http_basic' => true,
                    ],
                ],
            ]);
        }

        if ($this->calendarConfig !== []) {
            $container->loadFromExtension('calendar', $this->calendarConfig);
        }

        if (\in_array(MercureBundle::class, $this->extraBundles, true)) {
            $container->register('test.mercure_client', MockHttpClient::class)
                ->setFactory([RecordingHubClient::class, 'create']);
            $container->loadFromExtension('mercure', ['hubs' => ['default' => [
                'url' => 'http://localhost/.well-known/mercure',
                'http_client' => 'test.mercure_client',
                'jwt' => ['secret' => str_repeat('0123456789abcdef', 4), 'publish' => ['*'], 'subscribe' => [], 'claims' => ['iss' => 'http://localhost', 'sub' => 'test', 'client_id' => 'test']],
            ]]]);
        }

        // Stands in for the remote calendar server.
        if ($this->icalBody !== null) {
            $container->register('test.ical_response', MockResponse::class)->setArguments([$this->icalBody]);
            $container->register('calendar.ical.http_client', MockHttpClient::class)
                ->setArguments([[new Reference('test.ical_response')]]);
        }

        // What an application's services.yaml does for its own controllers.
        // EasyAdmin discovers dashboards and CRUD controllers through the tags
        // autoconfiguration applies, so they have to be real services.
        if (\in_array(EasyAdminBundle::class, $this->extraBundles, true)) {
            foreach ([TestDashboardController::class, EventCrudController::class] as $controller) {
                $container->register($controller, $controller)
                    ->setAutowired(true)
                    ->setAutoconfigured(true)
                    ->setPublic(true);
            }
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        // The very file an application is told to import in the README.
        $routes->import('@CalendarBundle/config/routes/calendar.yaml');

        if ($this->withApi) {
            $routes->import('@CalendarBundle/config/routes/api.yaml');
        }

        if ($this->withFeed) {
            $routes->import('@CalendarBundle/config/routes/ical.yaml');
        }

        // The EasyAdmin dashboard, only when that bundle is registered.
        if (\in_array(EasyAdminBundle::class, $this->extraBundles, true)) {
            $routes->import(__DIR__ . '/Fixtures/', 'attribute');

            // EasyAdmin 4.24+ generates its admin routes itself, from the
            // #[AdminDashboard] attribute. An application imports them exactly
            // like this; without it the dashboard has no URL at all.
            $routes->import('.', 'easyadmin.routes');
        }
    }
}
