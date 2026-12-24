<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

/**
 * The iCalendar feed and the external calendars, through real requests.
 */
class ICalTest extends FunctionalTestCase
{
    private const TOKEN = '0123456789abcdef0123456789abcdef';
    private const BODY = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:a\r\nDTSTART:20250115T090000Z\r\nDTEND:20250115T100000Z\r\nSUMMARY:<b>Externe</b>\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
    private const SOURCES = ['sources' => ['google' => ['url' => 'https://calendar.test/basic.ics']]];

    public function testTheFeedRequiresTheRightToken(): void
    {
        $client = $this->browser(['feed' => true, 'calendar' => ['ical' => ['feed' => ['token' => self::TOKEN]]]]);
        $this->persistEvent('Demain', '+1 day', '+1 day 1 hour');
        $this->persistEvent('Trop vieux', '-2 years', '-2 years 1 hour');

        $client->request('GET', '/events/feed/wrong.ics');
        $this->assertResponseStatusCodeSame(404);

        $client->request('GET', '/events/feed/' . self::TOKEN . '.ics');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'text/calendar; charset=utf-8');
        $body = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('SUMMARY:Demain', $body);
        $this->assertStringNotContainsString('Trop vieux', $body);

        $client->request('GET', '/events/feed/' . self::TOKEN . '.ics', server: [
            'HTTP_IF_NONE_MATCH' => $client->getResponse()->headers->get('ETag'),
        ]);
        $this->assertResponseStatusCodeSame(304);
    }

    public function testTheFeedIsDisabledWithoutAToken(): void
    {
        $client = $this->browser(['feed' => true]);

        $client->request('GET', '/events/feed/anything.ics');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testAWeakTokenIsRefused(): void
    {
        $client = $this->browser(['feed' => true, 'calendar' => ['ical' => ['feed' => ['token' => 'short']]]]);

        $client->request('GET', '/events/feed/short.ics');
        $this->assertResponseStatusCodeSame(500);
    }

    public function testExternalEventsAppearReadOnlyInEveryView(): void
    {
        $client = $this->browser(['ical_body' => self::BODY, 'calendar' => ['ical' => self::SOURCES]]);

        foreach (['/events/2025/01', '/events/week/2025-01-15', '/events/day/2025-01-15'] as $url) {
            $crawler = $client->request('GET', $url);

            $this->assertResponseIsSuccessful();
            $external = $crawler->filter('.calendar-event-external');
            $this->assertCount(1, $external, $url);
            $this->assertStringContainsString('<b>Externe</b>', $external->text(), 'the title must be escaped');
            $this->assertCount(0, $external->filter('a, form, b'));
        }
    }

    public function testTheApiReferencesExternalEvents(): void
    {
        $client = $this->browser(['api' => true, 'ical_body' => self::BODY, 'calendar' => ['ical' => self::SOURCES]]);
        $id = $this->persistEvent('Local')->getId();

        $client->request('GET', '/events/api/events?view=day&date=2025-01-15');
        $payload = $this->json($client);

        $this->assertSame([$id, $payload['events'][1]['id']], array_column($payload['events'], 'id'));
        $this->assertStringStartsWith('google:', $payload['events'][1]['id']);
        $this->assertTrue($payload['events'][1]['readOnly']);
        $this->assertContains($payload['events'][1]['id'], array_merge(...$payload['days'][0]['hours']));
    }
}
