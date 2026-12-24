<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\DependencyInjection;

use Doctrine\ORM\EntityManagerInterface;
use JeanSebastienChristophe\CalendarBundle\Api\ApiCsrfValidator;
use JeanSebastienChristophe\CalendarBundle\Api\CalendarApiController;
use JeanSebastienChristophe\CalendarBundle\Api\CalendarEventApiController;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventNormalizerInterface;
use JeanSebastienChristophe\CalendarBundle\Controller\CalendarController;
use JeanSebastienChristophe\CalendarBundle\DependencyInjection\CalendarExtension;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarEventVoter;
use JeanSebastienChristophe\CalendarBundle\Security\VoterEventFilter;
use JeanSebastienChristophe\CalendarBundle\Security\EventAccessChecker;
use JeanSebastienChristophe\CalendarBundle\Service\CalendarViewBuilder;
use JeanSebastienChristophe\CalendarBundle\Tests\Fixtures\OwnedEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Unit tests exercise the services directly, so a wiring mistake in
 * services.yaml (a missing argument, an unresolvable autowired type) would go
 * unnoticed until an application boots. Compile a container instead.
 */
class ContainerCompilationTest extends TestCase
{
    /**
     * Services are inspected before compile(): the bundle's controllers and
     * voter are only referenced through tags, whose compiler passes live in
     * FrameworkBundle and SecurityBundle. Without them the definitions look
     * unused and are removed, which would be a false negative here.
     *
     * @param array<string, mixed> $config
     * @return array{container: ContainerBuilder, definitions: string[], aliases: string[]}
     */
    private function compile(array $config = [], bool $withSecurityBundle = false): array
    {
        $container = new ContainerBuilder();

        $bundles = [
            'TurboBundle' => 'Symfony\UX\Turbo\TurboBundle',
            'StimulusBundle' => 'Symfony\UX\StimulusBundle\StimulusBundle',
            'DoctrineBundle' => 'Doctrine\Bundle\DoctrineBundle\DoctrineBundle',
        ];

        if ($withSecurityBundle) {
            $bundles['SecurityBundle'] = 'Symfony\Bundle\SecurityBundle\SecurityBundle';
        }

        $container->setParameter('kernel.bundles', $bundles);
        $container->setParameter('kernel.project_dir', sys_get_temp_dir());

        // Services an application gets from its other bundles.
        $container->setDefinition(
            'doctrine.orm.entity_manager',
            (new Definition(EntityManagerInterface::class))->setSynthetic(true)
        );
        $container->setAlias(EntityManagerInterface::class, 'doctrine.orm.entity_manager');
        $container->setDefinition(
            AssetMapperInterface::class,
            (new Definition(AssetMapperInterface::class))->setSynthetic(true)
        );

        if ($withSecurityBundle) {
            $container->setDefinition(
                'security.authorization_checker',
                (new Definition(AuthorizationCheckerInterface::class))->setSynthetic(true)
            );
        }

        $container->setDefinition(
            'security.csrf.token_manager',
            (new Definition(CsrfTokenManagerInterface::class))->setSynthetic(true)
        );

        (new CalendarExtension())->load([$config], $container);

        $definitions = array_keys($container->getDefinitions());
        $aliases = array_keys($container->getAliases());

        $container->compile();

        return ['container' => $container, 'definitions' => $definitions, 'aliases' => $aliases];
    }

    public function testTheContainerCompilesWithTheDefaultConfiguration(): void
    {
        ['definitions' => $definitions] = $this->compile();

        foreach ([
            CalendarController::class,
            CalendarViewBuilder::class,
            EventAccessChecker::class,
            CalendarApiController::class,
            CalendarEventApiController::class,
            ApiCsrfValidator::class,
        ] as $service) {
            $this->assertContains($service, $definitions);
        }

        $this->assertNotContains(
            CalendarEventVoter::class,
            $definitions,
            'the voter must stay unregistered while calendar.security is disabled'
        );
    }

    public function testTheContainerCompilesWithSecurityEnabled(): void
    {
        ['definitions' => $definitions] = $this->compile(
            ['security' => ['enabled' => true, 'roles' => ['edit' => 'ROLE_EDITOR']]],
            withSecurityBundle: true
        );

        $this->assertContains(CalendarEventVoter::class, $definitions);
    }

    /**
     * Private mode replaces an alias and injects the authorization checker into
     * the view builder's filter: exactly the kind of wiring a unit test misses.
     */
    public function testTheContainerCompilesInPrivateMode(): void
    {
        ['definitions' => $definitions] = $this->compile(
            ['event_class' => OwnedEvent::class, 'security' => ['enabled' => true, 'private' => true]],
            withSecurityBundle: true
        );

        $this->assertContains(VoterEventFilter::class, $definitions);
    }

    public function testTheContainerCompilesWithACustomTimezone(): void
    {
        ['container' => $container] = $this->compile(['timezone' => 'Pacific/Auckland']);

        $this->assertSame('Pacific/Auckland', $container->getParameter('calendar.timezone'));
    }

    /**
     * The API controller is autowired from an interface: without the alias in
     * services.yaml, compilation fails.
     */
    public function testTheEventNormalizerIsAliasedForAutowiring(): void
    {
        ['aliases' => $aliases] = $this->compile();

        $this->assertContains(CalendarEventNormalizerInterface::class, $aliases);
    }

    /**
     * The API CSRF validator refuses to be enabled without a token manager,
     * which would mean protecting nothing. The default configuration enables
     * it, so this also asserts the manager reference resolves.
     */
    public function testTheApiCsrfValidatorIsWiredByDefault(): void
    {
        ['definitions' => $definitions] = $this->compile();

        $this->assertContains(ApiCsrfValidator::class, $definitions);
    }

    /**
     * An application without SecurityBundle has no security.authorization_checker;
     * the '@?' reference must resolve to null instead of breaking the build.
     */
    public function testTheAccessCheckerToleratesAMissingAuthorizationChecker(): void
    {
        ['definitions' => $definitions] = $this->compile();

        $this->assertContains(EventAccessChecker::class, $definitions);
    }
}
