<?php

namespace JeanSebastienChristophe\CalendarBundle\DependencyInjection;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventOwnerInterface;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use Sabre\VObject\Component\VCalendar;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Twig\Extra\Intl\IntlExtension;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\UX\Turbo\StreamSourceRendererInterface;

class CalendarExtension extends Extension implements PrependExtensionInterface
{
    public function prepend(ContainerBuilder $container): void
    {
        if ($this->isAssetMapperAvailable($container)) {
            $container->prependExtensionConfig('framework', [
                'asset_mapper' => [
                    'paths' => [
                        __DIR__ . '/../../assets' => '@calendar-bundle',
                    ],
                ],
            ]);
        }

        $this->prependDoctrineMapping($container);
    }

    /**
     * Registers the Doctrine mapping for the bundle's own Event entity.
     *
     * Doctrine does not scan third-party bundles, so without this the shipped
     * entity is unknown to the ORM: make:migration generates nothing and the
     * first request fails with "not found in the chain configured namespaces".
     *
     * The mapping is only registered when the application actually uses the
     * bundle entity. An application mapping its own `event_class` must not
     * inherit a stray `calendar_events` table in its schema.
     */
    private function prependDoctrineMapping(ContainerBuilder $container): void
    {
        if (!$container->hasParameter('kernel.bundles')) {
            return;
        }

        $bundles = $container->getParameter('kernel.bundles');

        if (!\is_array($bundles) || !isset($bundles['DoctrineBundle'])) {
            return;
        }

        if (!$this->usesBundleEventEntity($container)) {
            return;
        }

        $container->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'CalendarBundle' => [
                        'type' => 'attribute',
                        'dir' => __DIR__ . '/../Entity',
                        'prefix' => 'JeanSebastienChristophe\CalendarBundle\Entity',
                        'alias' => 'Calendar',
                        'is_bundle' => false,
                    ],
                ],
            ],
        ]);
    }

    /**
     * Resolves `calendar.event_class` from the raw configs.
     *
     * prepend() runs before load(), so the processed configuration is not
     * available yet; the last declaration wins, mirroring how the Config
     * component merges scalar nodes.
     */
    private function usesBundleEventEntity(ContainerBuilder $container): bool
    {
        foreach (array_reverse($container->getExtensionConfig('calendar')) as $config) {
            if (isset($config['event_class'])) {
                return ltrim((string) $config['event_class'], '\\') === Event::class;
            }
        }

        // No explicit configuration: the default is the bundle entity.
        return true;
    }

    private function isAssetMapperAvailable(ContainerBuilder $container): bool
    {
        if (!interface_exists(AssetMapperInterface::class)) {
            return false;
        }

        if (!$container->hasParameter('kernel.bundles_metadata')) {
            return false;
        }

        // Check that FrameworkBundle 6.3 or higher is installed
        $bundlesMetadata = $container->getParameter('kernel.bundles_metadata');
        if (!\is_array($bundlesMetadata) || !isset($bundlesMetadata['FrameworkBundle'])) {
            return false;
        }

        // Symfony 8.2 moved AssetMapper from FrameworkBundle to its own bundle.
        return isset($bundlesMetadata['AssetMapperBundle'])
            || is_file($bundlesMetadata['FrameworkBundle']['path'] . '/Resources/config/asset_mapper.php');
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        // Vérifier les dépendances requises
        $this->checkRequiredBundles($container);

        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        // Vérifier que la classe implémente l'interface
        $this->validateEventClass($config['event_class']);

        // Stocker la configuration dans le container
        $container->setParameter('calendar.event_class', $config['event_class']);
        $container->setParameter('calendar.route_prefix', $config['route_prefix']);
        $container->setParameter('calendar.timezone', $config['timezone']);
        $container->setParameter('calendar.theme', $config['theme']);
        $container->setParameter('calendar.color_scheme', $config['color_scheme']);
        $container->setParameter('calendar.drag_and_drop', $config['drag_and_drop']);
        $container->setParameter('calendar.realtime.enabled', $config['realtime']['enabled']);
        $container->setParameter('calendar.realtime.topic', $config['realtime']['topic']);
        $container->setParameter('calendar.realtime.private', $config['realtime']['private'] ?? $config['security']['enabled']);
        $container->setParameter('calendar.assets', $config['assets']);
        $container->setParameter('calendar.assets.include_cdn', $config['assets']['include_cdn']);
        $container->setParameter('calendar.views', $config['views']);
        $container->setParameter('calendar.features', $config['features']);
        $container->setParameter('calendar.api.csrf', $config['api']['csrf']);
        $container->setParameter('calendar.ical.feed.token', $config['ical']['feed']['token']);
        $container->setParameter('calendar.ical.feed.name', $config['ical']['feed']['name']);
        $container->setParameter('calendar.ical.feed.past_days', $config['ical']['feed']['past_days']);
        $container->setParameter('calendar.ical.feed.future_days', $config['ical']['feed']['future_days']);
        $container->setParameter('calendar.ical.sources', $config['ical']['sources']);
        $container->setParameter('calendar.ical.cache_ttl', $config['ical']['cache_ttl']);
        $container->setParameter('calendar.ical.timeout', $config['ical']['timeout']);
        $container->setParameter('calendar.security.enabled', $config['security']['enabled']);
        $container->setParameter('calendar.security.admin_role', $config['security']['admin_role']);
        $container->setParameter('calendar.security.owner_only', $config['security']['owner_only']);
        $container->setParameter('calendar.security.private', $config['security']['private']);
        $container->setParameter('calendar.security.roles', $this->buildVoterRoles($config['security']['roles']));

        // Charger les services
        $loader = new YamlFileLoader(
            $container,
            new FileLocator(__DIR__ . '/../../config')
        );
        $loader->load('services.yaml');

        $this->registerIntlExtensionIfNeeded($container);
        $this->configureICal($config, $container, $loader);

        if ($config['realtime']['enabled']) {
            $this->assertRealtimeIsAvailable($container);
            $loader->load('realtime.yaml');
        }

        if ($config['security']['enabled']) {
            $this->assertSecurityBundleIsAvailable($container);
            $loader->load('security.yaml');

            if ($config['security']['private']) {
                $this->assertPrivateModeIsEffective($config['event_class'], $config['security']['owner_only']);
                $loader->load('security_private.yaml');
            }
        } elseif ($config['security']['private']) {
            throw new \LogicException(
                'calendar.security.private requires calendar.security.enabled to be true; '
                . 'without the voter there is nothing to filter events with.'
            );
        }
    }

    /**
     * Makes the calendar templates' `format_datetime` / `format_date` filters
     * work without the application having to install anything else.
     *
     * `twig/intl-extra` ships the filters but registers nothing: in a Symfony
     * application that job belongs to TwigExtraBundle. That bundle is not a
     * dependency of ours, so an application installing the calendar without it
     * got an "Unknown format_datetime filter" 500 on every calendar page.
     *
     * Registering the extension unconditionally is not an option either: Twig
     * refuses the same extension class twice, so we would break every
     * application that does have TwigExtraBundle. Hence the check.
     */
    private function registerIntlExtensionIfNeeded(ContainerBuilder $container): void
    {
        if (!class_exists(IntlExtension::class)) {
            return;
        }

        $bundles = $container->hasParameter('kernel.bundles')
            ? $container->getParameter('kernel.bundles')
            : [];

        if (\is_array($bundles) && isset($bundles['TwigExtraBundle'])) {
            return;
        }

        if ($container->has(IntlExtension::class)) {
            return;
        }

        $container->register(IntlExtension::class, IntlExtension::class)
            ->addTag('twig.extension');
    }

    private function assertRealtimeIsAvailable(ContainerBuilder $container): void
    {
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        if (!\is_array($bundles) || !isset($bundles['MercureBundle'])) {
            throw new \LogicException(
                "calendar.realtime requires MercureBundle.\nInstall it with: composer require symfony/mercure-bundle"
            );
        }

        if (!interface_exists(StreamSourceRendererInterface::class)) {
            throw new \LogicException(
                "calendar.realtime requires symfony/ux-turbo 3.1 or higher.\nUpgrade it with: composer require symfony/ux-turbo:^3.1"
            );
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function configureICal(array $config, ContainerBuilder $container, YamlFileLoader $loader): void
    {
        $hasFeed = $config['ical']['feed']['token'] !== null;
        $hasSources = $config['ical']['sources'] !== [];

        if (!$hasFeed && !$hasSources) {
            return;
        }

        // The feed is read by a server that has no user, and sources belong to
        // the application as a whole: neither can honour a per-user calendar.
        if ($config['security']['private']) {
            throw new \LogicException(
                'calendar.ical cannot be combined with calendar.security.private: the feed would publish '
                . 'every user\'s events under one URL, and external calendars would be shown to every user.'
            );
        }

        if (!class_exists(VCalendar::class)) {
            throw new \LogicException(
                "calendar.ical requires sabre/vobject.\nInstall it with: composer require sabre/vobject"
            );
        }

        if (!$hasSources) {
            return;
        }

        if (!class_exists(HttpClient::class)) {
            throw new \LogicException(
                "calendar.ical.sources requires the Symfony HTTP client.\nInstall it with: composer require symfony/http-client"
            );
        }

        $loader->load('ical_sources.yaml');
    }

    /**
     * Maps the configured per-action roles onto the voter attributes, so the
     * configuration stays readable (`roles.edit`) while the voter keeps
     * working with the attribute constants it votes on.
     *
     * @param array<string, string|null> $roles
     * @return array<string, string|null>
     */
    private function buildVoterRoles(array $roles): array
    {
        return [
            CalendarPermissions::VIEW => $roles['view'] ?? null,
            CalendarPermissions::CREATE => $roles['create'] ?? null,
            CalendarPermissions::EDIT => $roles['edit'] ?? null,
            CalendarPermissions::DELETE => $roles['delete'] ?? null,
        ];
    }

    /**
     * Enabling calendar.security without SecurityBundle would silently grant
     * everything: the voter cannot be registered and EventAccessChecker has no
     * authorization checker to delegate to. Fail loudly instead.
     */
    private function assertSecurityBundleIsAvailable(ContainerBuilder $container): void
    {
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        if (\is_array($bundles) && isset($bundles['SecurityBundle'])) {
            return;
        }

        throw new \LogicException(
            "calendar.security.enabled is true but SecurityBundle is not registered.\n" .
            "Install it with: composer require symfony/security-bundle\n" .
            "Or set calendar.security.enabled to false to keep the calendar unauthorized."
        );
    }

    /**
     * Private mode hides an event by asking who owns it. When the entity has no
     * owner, or when ownership is not checked, the voter grants VIEW to every
     * authenticated user: the setting would then promise a per-user calendar
     * while showing everyone's events. Fail loudly instead.
     */
    private function assertPrivateModeIsEffective(string $eventClass, bool $ownerOnly): void
    {
        if (!$ownerOnly) {
            throw new \LogicException(
                "calendar.security.private requires calendar.security.owner_only to be true.\n" .
                "With owner_only disabled, ownership is not checked and every user would see every event."
            );
        }

        if (!is_subclass_of($eventClass, CalendarEventOwnerInterface::class)) {
            throw new \LogicException(sprintf(
                "calendar.security.private requires an event class with an owner, but \"%s\" does not implement \"%s\".\n" .
                "Without an owner, every user would see every event. Implement the interface on your own entity and set calendar.event_class.\n" .
                "To filter on something other than ownership, leave private disabled and alias CalendarEventFilterInterface to your own filter.",
                $eventClass,
                CalendarEventOwnerInterface::class
            ));
        }
    }

    /**
     * Vérifie que les bundles requis sont installés
     */
    private function checkRequiredBundles(ContainerBuilder $container): void
    {
        $requiredBundles = [
            'Symfony\UX\Turbo\TurboBundle' => [
                'name' => 'Turbo Bundle',
                'package' => 'symfony/ux-turbo',
                'command' => 'composer require symfony/ux-turbo',
            ],
            'Symfony\UX\StimulusBundle\StimulusBundle' => [
                'name' => 'Stimulus Bundle',
                'package' => 'symfony/stimulus-bundle',
                'command' => 'composer require symfony/stimulus-bundle',
            ],
        ];

        $bundles = $container->getParameter('kernel.bundles');
        $missingBundles = [];

        foreach ($requiredBundles as $bundleClass => $bundleInfo) {
            if (!isset($bundles[$this->getBundleName($bundleClass)])) {
                $missingBundles[] = $bundleInfo;
            }
        }

        if (!empty($missingBundles)) {
            $this->throwMissingBundlesException($missingBundles);
        }

        // Vérifier AssetMapper
        if (!interface_exists(AssetMapperInterface::class)) {
            throw new \LogicException(
                "CalendarBundle requires Symfony AssetMapper.\n" .
                "Install it with: composer require symfony/asset-mapper\n" .
                "Then run: php bin/console importmap:install"
            );
        }
    }

    /**
     * Extrait le nom du bundle depuis son FQCN
     */
    private function getBundleName(string $bundleClass): string
    {
        $parts = explode('\\', $bundleClass);
        return end($parts);
    }

    /**
     * Lance une exception avec un message clair sur les bundles manquants
     */
    private function throwMissingBundlesException(array $missingBundles): void
    {
        $message = "CalendarBundle requires the following bundles to be installed:\n\n";

        foreach ($missingBundles as $bundle) {
            $message .= sprintf(
                "  - %s (%s)\n    Install with: %s\n\n",
                $bundle['name'],
                $bundle['package'],
                $bundle['command']
            );
        }

        $message .= "After installation, make sure to:\n";
        $message .= "  1. Clear cache: php bin/console cache:clear\n";
        $message .= "  2. Install assets: php bin/console importmap:install\n";

        throw new \LogicException($message);
    }

    /**
     * Valide que la classe d'événement implémente l'interface CalendarEventInterface
     */
    private function validateEventClass(string $eventClass): void
    {
        if (!class_exists($eventClass)) {
            throw new \InvalidArgumentException(
                sprintf('The event class "%s" does not exist.', $eventClass)
            );
        }

        if (!is_subclass_of($eventClass, CalendarEventInterface::class)) {
            throw new \InvalidArgumentException(
                sprintf(
                    'The event class "%s" must implement "%s".',
                    $eventClass,
                    CalendarEventInterface::class
                )
            );
        }

        $reflectionClass = new \ReflectionClass($eventClass);
        if (!$reflectionClass->isInstantiable()) {
            throw new \InvalidArgumentException(
                sprintf('The event class "%s" must be instantiable.', $eventClass)
            );
        }

        $constructor = $reflectionClass->getConstructor();
        if ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0) {
            throw new \InvalidArgumentException(
                sprintf('The event class "%s" must have no required constructor arguments.', $eventClass)
            );
        }
    }
}
