<?php

namespace JeanSebastienChristophe\CalendarBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('calendar');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()
                ->scalarNode('event_class')
                    ->defaultValue('JeanSebastienChristophe\CalendarBundle\Entity\Event')
                    ->info('FQCN of the entity implementing CalendarEventInterface')
                ->end()
                ->scalarNode('route_prefix')
                    ->defaultValue('/events')
                    ->info('Prefix for calendar routes')
                ->end()
                ->scalarNode('theme')
                    ->defaultValue('bootstrap')
                    ->info('Theme to use: auto, bootstrap, tailwind, default')
                ->end()
                ->arrayNode('assets')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('include_cdn')
                            ->defaultFalse()
                            ->info('Load third-party CDN assets for the selected theme. Currently only Bootstrap is supported.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('views')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('enabled')
                            ->defaultValue(['month', 'week', 'day'])
                            ->scalarPrototype()->end()
                            ->info('Enabled calendar views (month, week, day)')
                        ->end()
                        ->scalarNode('default')
                            ->defaultValue('month')
                            ->info('Default calendar view')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('security')
                    ->addDefaultsIfNotSet()
                    ->info('Authorization for the calendar actions. Disabled by default: enabling it is a behaviour change for existing applications.')
                    ->children()
                        ->booleanNode('enabled')
                            ->defaultFalse()
                            ->info('Register the calendar voter and enforce it in the controllers. Requires SecurityBundle.')
                        ->end()
                        ->scalarNode('admin_role')
                            ->defaultValue('ROLE_ADMIN')
                            ->info('Role bypassing every check, including ownership. Set to null to disable the bypass.')
                        ->end()
                        ->booleanNode('owner_only')
                            ->defaultTrue()
                            ->info('Restrict edit/delete to the event owner, for entities implementing CalendarEventOwnerInterface.')
                        ->end()
                        ->arrayNode('roles')
                            ->addDefaultsIfNotSet()
                            ->info('Role required per action; null means no role requirement beyond being authenticated.')
                            ->children()
                                ->scalarNode('view')->defaultNull()->end()
                                ->scalarNode('create')->defaultNull()->end()
                                ->scalarNode('edit')->defaultNull()->end()
                                ->scalarNode('delete')->defaultNull()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('features')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('all_day_events')
                            ->defaultTrue()
                            ->info('Enable all-day events')
                        ->end()
                        ->booleanNode('colors')
                            ->defaultTrue()
                            ->info('Enable event colors')
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
