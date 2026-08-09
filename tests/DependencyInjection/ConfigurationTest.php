<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\DependencyInjection;

use JeanSebastienChristophe\CalendarBundle\DependencyInjection\Configuration;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Tests\Fixtures\CustomEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

class ConfigurationTest extends TestCase
{
    private Configuration $configuration;
    private Processor $processor;

    protected function setUp(): void
    {
        $this->configuration = new Configuration();
        $this->processor = new Processor();
    }

    public function testDefaultConfiguration(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            []
        );

        $this->assertEquals('/events', $config['route_prefix']);
        $this->assertEquals(Event::class, $config['event_class']);
        $this->assertEquals('bootstrap', $config['theme']);
        $this->assertFalse($config['assets']['include_cdn']);
        $this->assertEquals(['month', 'week', 'day'], $config['views']['enabled']);
        $this->assertEquals('month', $config['views']['default']);
        $this->assertTrue($config['features']['all_day_events']);
        $this->assertTrue($config['features']['colors']);
    }

    public function testCustomEventClass(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['event_class' => CustomEvent::class]
            ]
        );

        $this->assertEquals(CustomEvent::class, $config['event_class']);
    }

    public function testCustomTheme(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['theme' => 'tailwind']
            ]
        );

        $this->assertEquals('tailwind', $config['theme']);
    }

    public function testIncludeCdnAssets(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['assets' => ['include_cdn' => true]]
            ]
        );

        $this->assertTrue($config['assets']['include_cdn']);
    }

    public function testCustomRoutePrefix(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['route_prefix' => '/calendar']
            ]
        );

        $this->assertEquals('/calendar', $config['route_prefix']);
    }

    public function testCustomViewsEnabled(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['views' => ['enabled' => ['month', 'week', 'day']]]
            ]
        );

        $this->assertEquals(['month', 'week', 'day'], $config['views']['enabled']);
    }

    public function testCustomDefaultView(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['views' => ['default' => 'week']]
            ]
        );

        $this->assertEquals('week', $config['views']['default']);
    }

    public function testDisableAllDayEvents(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['features' => ['all_day_events' => false]]
            ]
        );

        $this->assertFalse($config['features']['all_day_events']);
    }

    public function testDisableColors(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['features' => ['colors' => false]]
            ]
        );

        $this->assertFalse($config['features']['colors']);
    }

    public function testCompleteCustomConfiguration(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                [
                    'route_prefix' => '/my-calendar',
                    'views' => [
                        'enabled' => ['month', 'week'],
                        'default' => 'week',
                    ],
                    'features' => [
                        'all_day_events' => true,
                        'colors' => false,
                    ],
                ]
            ]
        );

        $this->assertEquals('/my-calendar', $config['route_prefix']);
        $this->assertEquals(['month', 'week'], $config['views']['enabled']);
        $this->assertEquals('week', $config['views']['default']);
        $this->assertTrue($config['features']['all_day_events']);
        $this->assertFalse($config['features']['colors']);
    }

    public function testMultipleConfigurationArraysAreMerged(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['route_prefix' => '/events'],
                ['views' => ['default' => 'day']],
                ['features' => ['colors' => false]],
            ]
        );

        $this->assertEquals('/events', $config['route_prefix']);
        $this->assertEquals('day', $config['views']['default']);
        $this->assertFalse($config['features']['colors']);
    }

    // --- Security -----------------------------------------------------------

    public function testSecurityIsDisabledByDefault(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, []);

        // Enabling authorization would change the behaviour of every existing
        // application, so it must stay opt-in.
        $this->assertFalse($config['security']['enabled']);
        $this->assertSame('ROLE_ADMIN', $config['security']['admin_role']);
        $this->assertTrue($config['security']['owner_only']);
        $this->assertFalse($config['security']['private'], 'a calendar is shared unless asked otherwise');
        $this->assertSame(
            ['view' => null, 'create' => null, 'edit' => null, 'delete' => null],
            $config['security']['roles']
        );
    }

    public function testSecurityCanBeFullyConfigured(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [[
            'security' => [
                'enabled' => true,
                'admin_role' => 'ROLE_SUPER_ADMIN',
                'owner_only' => false,
                'roles' => [
                    'view' => 'ROLE_USER',
                    'delete' => 'ROLE_CALENDAR_MANAGER',
                ],
            ],
        ]]);

        $this->assertTrue($config['security']['enabled']);
        $this->assertSame('ROLE_SUPER_ADMIN', $config['security']['admin_role']);
        $this->assertFalse($config['security']['owner_only']);
        $this->assertSame('ROLE_USER', $config['security']['roles']['view']);
        $this->assertSame('ROLE_CALENDAR_MANAGER', $config['security']['roles']['delete']);
        $this->assertNull($config['security']['roles']['edit']);
    }

    public function testAdminRoleBypassCanBeDisabled(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, [[
            'security' => ['admin_role' => null],
        ]]);

        $this->assertNull($config['security']['admin_role']);
    }

    public function testTimezoneDefaultsToNull(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, []);

        $this->assertNull($config['timezone'], 'null keeps PHP\'s default');
        $this->assertSame(
            'Pacific/Auckland',
            $this->processor->processConfiguration($this->configuration, [['timezone' => 'Pacific/Auckland']])['timezone']
        );
    }

    public function testApiCsrfIsEnabledByDefault(): void
    {
        $config = $this->processor->processConfiguration($this->configuration, []);

        $this->assertTrue($config['api']['csrf']);
        $this->assertFalse(
            $this->processor->processConfiguration($this->configuration, [['api' => ['csrf' => false]]])['api']['csrf']
        );
    }

    public function testTreeBuilderHasCorrectRootName(): void
    {
        $treeBuilder = $this->configuration->getConfigTreeBuilder();

        $this->assertEquals('calendar', $treeBuilder->buildTree()->getName());
    }

    public function testEmptyViewsEnabledArray(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['views' => ['enabled' => []]]
            ]
        );

        $this->assertEmpty($config['views']['enabled']);
    }

    public function testSingleViewEnabled(): void
    {
        $config = $this->processor->processConfiguration(
            $this->configuration,
            [
                ['views' => ['enabled' => ['day']]]
            ]
        );

        $this->assertEquals(['day'], $config['views']['enabled']);
    }
}
