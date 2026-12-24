<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use Symfony\Component\Config\Loader\LoaderInterface;

/**
 * The default config/routes.yaml of a Symfony application imports
 * "routing.controllers": every service tagged routing.controller, which
 * autoconfiguration adds to any controller having a #[Route], bundles included.
 *
 * The JSON API and the iCalendar feed must only be published by importing their
 * own route file.
 */
class RouteExposureTest extends FunctionalTestCase
{
    public function testTheApiAndTheFeedAreNotPublishedByTheDefaultRoutesOfAnApplication(): void
    {
        $this->browser();
        $loader = static::getContainer()->get('routing.loader');
        $this->assertInstanceOf(LoaderInterface::class, $loader);

        $names = array_keys($loader->load('routing.controllers')->all());

        // Guards against a loader that would simply have found nothing.
        $this->assertContains('calendar_index', $names);
        $this->assertSame([], array_values(array_filter(
            $names,
            static fn (string $name) => str_starts_with($name, 'calendar_api') || str_starts_with($name, 'calendar_ical')
        )));
    }

    public function testTheyStillWorkOnceImported(): void
    {
        $client = $this->browser(['api' => true, 'feed' => true]);

        $client->request('GET', '/events/api/events');
        $this->assertResponseIsSuccessful();
    }
}
