<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use JeanSebastienChristophe\CalendarBundle\Api\ApiCsrfValidator;

/**
 * The JSON API over real HTTP.
 *
 * The point of doing this functionally is the CSRF contract: the token is
 * issued by one request and spent by another, through a session cookie the
 * browser carries between them. A unit test can only assert each half against
 * a mocked token manager — it cannot show that the token a client reads is the
 * token the write endpoints accept.
 */
class CalendarApiTest extends FunctionalTestCase
{
    /**
     * @param array<string, mixed> $calendar
     * @return array{calendar: array<string, mixed>, api: bool}
     */
    private static function withApi(array $calendar = []): array
    {
        return ['calendar' => $calendar, 'api' => true];
    }

    // --- Opt-in -------------------------------------------------------------

    /**
     * Upgrading the bundle must never start publishing events: the API routes
     * only exist once the application imports them.
     */
    public function testTheApiRoutesDoNotExistUnlessImported(): void
    {
        $client = $this->browser();

        $client->request('GET', '/events/api/events');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testTheReadEndpointAnswersOnceImported(): void
    {
        $client = $this->browser(self::withApi());

        $client->request('GET', '/events/api/events');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
    }

    // --- Payload ------------------------------------------------------------

    public function testTheMonthPayloadReferencesEventsByIdAndListsThemOnce(): void
    {
        $client = $this->browser(self::withApi());
        $this->persistEvent(title: 'Salon', start: '2025-01-15 00:00:00', end: '2025-01-17 23:59:59', allDay: true);

        $client->request('GET', '/events/api/events?view=month&date=2025-01-15');
        $payload = $this->json($client);

        $this->assertSame('month', $payload['view']);
        $this->assertCount(1, $payload['events'], 'a multi-day event is listed once');

        $id = $payload['events'][0]['id'];
        $days = [];

        foreach ($payload['weeks'] as $week) {
            foreach ($week as $cell) {
                if ($cell !== null && \in_array($id, $cell['events'], true)) {
                    $days[] = $cell['date'];
                }
            }
        }

        $this->assertSame(['2025-01-15', '2025-01-16', '2025-01-17'], $days);
    }

    public function testAnUnparsableDateIsRejected(): void
    {
        $client = $this->browser(self::withApi());

        $client->request('GET', '/events/api/events?date=2025-13-45');

        $this->assertResponseStatusCodeSame(400);
    }

    // --- CSRF round-trip ----------------------------------------------------

    /**
     * The flow the README documents, end to end: read the calendar, keep the
     * token it hands out, spend it on a write.
     */
    public function testTheTokenHandedOutByTheReadEndpointIsAcceptedByAWrite(): void
    {
        $client = $this->browser(self::withApi());

        $client->request('GET', '/events/api/events');
        $token = $this->json($client)['csrfToken'] ?? null;

        $this->assertIsString($token, 'the read endpoint must hand a token out');

        $client->request(
            'POST',
            '/events/api/events',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_' . str_replace('-', '_', strtoupper(ApiCsrfValidator::HEADER)) => $token,
            ],
            content: json_encode([
                'title' => 'Réunion',
                'startDate' => '2025-01-15T10:00:00+01:00',
                'endDate' => '2025-01-15T11:00:00+01:00',
            ])
        );

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('Réunion', $this->json($client)['title']);
    }

    public function testAWriteWithoutTheTokenIsRefused(): void
    {
        $client = $this->browser(self::withApi());

        $client->request(
            'POST',
            '/events/api/events',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['title' => 'Réunion'])
        );

        $this->assertResponseStatusCodeSame(403);
        $this->assertStringContainsString(ApiCsrfValidator::HEADER, $this->json($client)['error']);
    }

    public function testTheTokenIsAbsentWhenCsrfIsDisabled(): void
    {
        $client = $this->browser(self::withApi(['api' => ['csrf' => false]]));

        $client->request('GET', '/events/api/events');

        $this->assertArrayNotHasKey('csrfToken', $this->json($client));
    }

    public function testAWriteNeedsNoTokenWhenCsrfIsDisabled(): void
    {
        $client = $this->browser(self::withApi(['api' => ['csrf' => false]]));

        $client->request(
            'POST',
            '/events/api/events',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode([
                'title' => 'Sans jeton',
                'startDate' => '2025-01-15T10:00:00+01:00',
                'endDate' => '2025-01-15T11:00:00+01:00',
            ])
        );

        $this->assertResponseStatusCodeSame(201);
    }

    // --- Write semantics ----------------------------------------------------

    public function testAnInvalidPayloadIsRejectedWithItsFieldNames(): void
    {
        $client = $this->browser(self::withApi(['api' => ['csrf' => false]]));

        $client->request(
            'POST',
            '/events/api/events',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['title' => ''])
        );

        $this->assertResponseStatusCodeSame(422);
        $this->assertNotEmpty($this->json($client)['violations']);
    }

    public function testTheWrittenEventComesBackFromTheReadEndpoint(): void
    {
        $client = $this->browser(self::withApi(['api' => ['csrf' => false]]));

        $client->request(
            'POST',
            '/events/api/events',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode([
                'title' => 'Aller-retour',
                'startDate' => '2025-01-15T10:00:00+01:00',
                'endDate' => '2025-01-15T11:00:00+01:00',
            ])
        );
        $this->assertResponseStatusCodeSame(201);

        $client->request('GET', '/events/api/events?view=day&date=2025-01-15');

        $titles = array_column($this->json($client)['events'], 'title');
        $this->assertContains('Aller-retour', $titles);
    }

    public function testDeletingThroughTheApiRemovesItFromTheCalendar(): void
    {
        $client = $this->browser(self::withApi(['api' => ['csrf' => false]]));
        $event = $this->persistEvent(title: 'A supprimer');

        $client->request('DELETE', '/events/api/events/' . $event->getId());
        $this->assertResponseStatusCodeSame(204);

        $client->request('GET', '/events/api/events?view=day&date=2025-01-15');
        $this->assertSame([], $this->json($client)['events']);
    }
}
