<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

/**
 * The pages an application gets by importing the bundle's routes file.
 *
 * These assertions are deliberately about wiring rather than markup: that the
 * routes match, the templates resolve, the Twig extension is registered and
 * the events reach the page.
 */
class CalendarPagesTest extends FunctionalTestCase
{
    public function testTheIndexRedirectsToTheDefaultView(): void
    {
        $client = $this->browser();
        $client->request('GET', '/events');

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testTheMonthViewRendersItsEvents(): void
    {
        $client = $this->browser();
        $this->persistEvent(title: 'Réunion de service');

        $crawler = $client->request('GET', '/events/2025/01');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Réunion de service', $crawler->html());
    }

    public function testAnEventOutsideTheMonthIsNotRendered(): void
    {
        $client = $this->browser();
        $this->persistEvent(title: 'Hors periode', start: '2025-06-10 10:00:00', end: '2025-06-10 11:00:00');

        $crawler = $client->request('GET', '/events/2025/01');

        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString('Hors periode', $crawler->html());
    }

    public function testTheWeekViewRendersTheEventsOfItsRange(): void
    {
        $client = $this->browser();
        $this->persistEvent(title: 'Point hebdo');

        $crawler = $client->request('GET', '/events/week/2025-01-15');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Point hebdo', $crawler->html());
    }

    public function testTheDayViewRendersTheEventsOfThatDay(): void
    {
        $client = $this->browser();
        $this->persistEvent(title: 'Entretien');

        $crawler = $client->request('GET', '/events/day/2025-01-15');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Entretien', $crawler->html());
    }

    /**
     * The standalone layout renders importmap('app'), so the page only works
     * in an application exposing that entrypoint — a requirement the README
     * states and that nothing else verifies.
     */
    public function testTheStandalonePageRendersTheApplicationEntrypoint(): void
    {
        $client = $this->browser();
        $crawler = $client->request('GET', '/events/2025/01');

        $this->assertResponseIsSuccessful();
        $this->assertGreaterThan(
            0,
            $crawler->filter('script[type="importmap"]')->count(),
            'the calendar layout must render the AssetMapper importmap'
        );
    }

    public function testTheThemeStylesheetIsRendered(): void
    {
        $client = $this->browser();
        $crawler = $client->request('GET', '/events/2025/01');

        $this->assertStringContainsString('calendar', $crawler->filter('head')->html());
    }

    public function testTheRoutePrefixIsConfigurable(): void
    {
        $client = $this->browser(['calendar' => ['route_prefix' => '/calendrier']]);

        $client->request('GET', '/calendrier/2025/01');
        $this->assertResponseIsSuccessful();

        $client->request('GET', '/events/2025/01');
        $this->assertResponseStatusCodeSame(404, '/events must no longer exist once the prefix moved');
    }

    /**
     * The routes are declared by attribute, so disabling a view does not remove
     * its URL. What `views.enabled` controls is the rendering:
     * buildFrameContext() renormalizes the view, so a disabled week degrades to
     * the default view instead of erroring. This pins that contract down —
     * a link left in a bookmark must not turn into a 404 or a 500.
     */
    public function testADisabledViewFallsBackToTheDefaultInsteadOfFailing(): void
    {
        $client = $this->browser([
            'calendar' => ['views' => ['enabled' => ['month'], 'default' => 'month']],
        ]);

        $crawler = $client->request('GET', '/events/week/2025-01-15');

        $this->assertResponseIsSuccessful();
        $this->assertGreaterThan(
            0,
            $crawler->filter('.calendar-grid')->count(),
            'the month grid is rendered, not the week time grid'
        );
    }

    public function testAnEnabledWeekViewRendersTheTimeGridInstead(): void
    {
        $client = $this->browser();

        $crawler = $client->request('GET', '/events/week/2025-01-15');

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            0,
            $crawler->filter('.calendar-grid')->count(),
            'the week view must not fall back to the month grid when it is enabled'
        );
    }

    /**
     * Light must print nothing at all, so that upgrading changes no page.
     */
    #[\PHPUnit\Framework\Attributes\TestWith(['light', null, null])]
    #[\PHPUnit\Framework\Attributes\TestWith(['dark', 'dark', 'dark'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['auto', 'auto', null])]
    public function testTheColorSchemeIsAppliedToThePageTheCalendarAndTheModal(string $scheme, ?string $attribute, ?string $bootstrap): void
    {
        $crawler = $this->browser(['calendar' => ['color_scheme' => $scheme]])->request('GET', '/events/2025/01');

        foreach (['html', '[data-controller="calendar"]', 'turbo-frame#event-modal'] as $selector) {
            $this->assertSame($attribute, $crawler->filter($selector)->attr('data-calendar-color-scheme'), $selector);
            $this->assertSame($bootstrap, $crawler->filter($selector)->attr('data-bs-theme'), $selector);
        }
    }
}
