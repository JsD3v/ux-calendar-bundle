<?php

namespace JeanSebastienChristophe\CalendarBundle\Api;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventNormalizerInterface;
use JeanSebastienChristophe\CalendarBundle\ICal\ExternalEvent;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use JeanSebastienChristophe\CalendarBundle\Security\EventAccessChecker;
use JeanSebastienChristophe\CalendarBundle\Service\CalendarViewBuilder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Read-only JSON view of the calendar, for front-ends that render it
 * themselves instead of using the bundled Twig views.
 *
 * The routes are deliberately not part of `config/routes/calendar.yaml`: the
 * bundle must never start exposing event data on upgrade. Opt in explicitly:
 *
 *     calendar_bundle_api:
 *         resource: '@CalendarBundle/config/routes/api.yaml'
 *
 * The endpoint honours `calendar.security` like every other calendar action,
 * but note that authorization is opt-in too — an application importing these
 * routes without enabling `calendar.security` publishes its events to anyone
 * who can reach the URL.
 *
 * The payload references events by id and lists them once under `events`, so a
 * multi-day event is not repeated on every day it spans.
 */
#[Route('%calendar.route_prefix%/api')]
class CalendarApiController
{
    private readonly \DateTimeZone $timezone;

    public function __construct(
        private readonly CalendarViewBuilder $viewBuilder,
        private readonly CalendarEventNormalizerInterface $normalizer,
        private readonly EventAccessChecker $accessChecker,
        private readonly ApiCsrfValidator $csrf,
        ?string $timezone = null,
    ) {
        $this->timezone = new \DateTimeZone($timezone ?? date_default_timezone_get());
    }

    #[Route('/events', name: 'calendar_api_events', methods: ['GET'])]
    public function events(Request $request): JsonResponse
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::VIEW);

        $view = $this->viewBuilder->normalizeView((string) $request->query->get('view', 'month'));
        $date = $this->parseDate((string) $request->query->get('date', ''));

        if ($date === null) {
            return new JsonResponse([
                'error' => 'The "date" parameter must be a valid YYYY-MM-DD date.',
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        $model = $this->viewBuilder->build($view, $date);

        $payload = [
            'view' => $view,
            'date' => $date->format('Y-m-d'),
            'enabledViews' => $this->viewBuilder->enabledViews(),
            'timezone' => $this->timezone->getName(),
            'events' => array_map(
                fn (CalendarEventInterface $event) => $event instanceof ExternalEvent
                    ? $this->normalizeExternal($event)
                    : $this->normalizer->normalize($event),
                $model['events']
            ),
        ] + $this->structure($view, $model);

        // Hand the write token out here: a JSON client has no rendered form to
        // read one from. Absent when calendar.api.csrf is disabled.
        if (($token = $this->csrf->currentToken()) !== null) {
            $payload['csrfToken'] = $token;
        }

        return new JsonResponse($payload);
    }

    /**
     * Defaults to today when the parameter is absent; returns null when it is
     * present but unparsable, so the caller can answer 400 rather than
     * silently serving another day.
     */
    private function parseDate(string $date): ?\DateTime
    {
        if ($date === '') {
            // "Today" in the calendar's timezone, not the server's.
            return new \DateTime('today', $this->timezone);
        }

        // "!" resets the time part to 00:00:00.
        $parsed = \DateTime::createFromFormat('!Y-m-d', $date);

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return null;
        }

        return $parsed;
    }

    /**
     * @param array<string, mixed> $model
     * @return array<string, mixed>
     */
    private function structure(string $view, array $model): array
    {
        if ($view === 'month') {
            return [
                'year' => $model['year'],
                'month' => $model['month'],
                'weeks' => array_map(
                    fn (array $week) => array_map(
                        fn (?array $cell) => $cell === null ? null : [
                            'date' => $cell['date']->format('Y-m-d'),
                            'day' => $cell['day'],
                            'isToday' => $cell['is_today'],
                            'events' => $this->ids($cell['events']),
                        ],
                        $week
                    ),
                    $model['calendar_data']
                ),
            ];
        }

        $structure = [
            'days' => array_map(
                fn (array $column) => [
                    'date' => $column['date']->format('Y-m-d'),
                    'isToday' => $column['is_today'],
                    'allDay' => $this->ids($column['all_day']),
                    'hours' => array_map(fn (array $events) => $this->ids($events), $column['hours']),
                ],
                $model['day_columns']
            ),
        ];

        if ($view === 'week') {
            $structure['range'] = [
                'start' => $model['week_start']->format('Y-m-d'),
                'end' => $model['week_end']->format('Y-m-d'),
            ];
        }

        return $structure;
    }

    /**
     * Not handed to CalendarEventNormalizerInterface: an application's own
     * normalizer expects its own entity.
     *
     * @return array<string, mixed>
     */
    private function normalizeExternal(ExternalEvent $event): array
    {
        return [
            'id' => $event->getExternalReference(),
            'title' => $event->getTitle(),
            'description' => $event->getDescription(),
            'start' => $event->getStartDate()->format(\DateTimeInterface::ATOM),
            'end' => $event->getEndDate()->format(\DateTimeInterface::ATOM),
            'allDay' => $event->isAllDay(),
            'color' => $event->getColor(),
            'readOnly' => true,
            'source' => $event->getSource(),
        ];
    }

    /**
     * @param CalendarEventInterface[] $events
     * @return array<int, int|string|null>
     */
    private function ids(array $events): array
    {
        return array_values(array_map(
            static fn (CalendarEventInterface $event) => $event instanceof ExternalEvent
                ? $event->getExternalReference()
                : $event->getId(),
            $events
        ));
    }
}
