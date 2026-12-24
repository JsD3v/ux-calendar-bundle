<?php

namespace JeanSebastienChristophe\CalendarBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventFilterInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventRangeRepositoryInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventRepositoryInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\ExternalEventProviderInterface;

/**
 * Builds the calendar view model (month grid, week/day columns) from the
 * configured event repository.
 *
 * This service holds the whole calendar domain logic and knows nothing about
 * HTTP, routing or templating: the URLs shown by the bundled templates (`nav`,
 * `view_links`) are built by the controller, which alone can generate them.
 * Any consumer — the bundled Twig views, a JSON endpoint, an application's own
 * controller — therefore sees exactly the same model.
 */
class CalendarViewBuilder
{
    private readonly \DateTimeZone $timezone;

    /**
     * @param array{enabled: string[], default: string} $views
     * @param string|null $timezone the calendar's timezone, used to decide
     *        which day is "today"; null keeps PHP's default
     * @param ExternalEventProviderInterface|null $externalEvents read-only
     *        events merged into every view; see calendar.ical.sources
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly string $eventClass,
        private readonly array $views = ['enabled' => ['month'], 'default' => 'month'],
        private readonly ?CalendarEventFilterInterface $filter = null,
        ?string $timezone = null,
        private readonly ?ExternalEventProviderInterface $externalEvents = null,
    ) {
        $this->timezone = new \DateTimeZone($timezone ?? date_default_timezone_get());
    }

    /**
     * Today in the calendar's timezone.
     *
     * Computing it from the server default would mark the wrong cell for any
     * consumer in another zone, which the JSON API makes easy to hit.
     */
    private function today(): string
    {
        return (new \DateTime('now', $this->timezone))->format('Y-m-d');
    }

    /**
     * @param CalendarEventInterface[] $events
     * @return CalendarEventInterface[]
     */
    private function visible(array $events): array
    {
        return $this->filter === null ? array_values($events) : $this->filter->filter($events);
    }

    /**
     * Builds the view model for the given view and reference date.
     *
     * The returned shape depends on the (normalized) view:
     * - month: year, month, calendar_data, events
     * - week:  week_start, week_end, day_columns, events
     * - day:   day_columns, events
     *
     * @return array<string, mixed>
     */
    public function build(string $view, \DateTimeInterface $date): array
    {
        $view = $this->normalizeView($view);
        $date = $this->toDateTime($date);

        return match ($view) {
            'week' => $this->buildWeek($date),
            'day' => $this->buildDay($date),
            default => $this->buildMonth((int) $date->format('Y'), (int) $date->format('m')),
        };
    }

    /**
     * @return array{year: int, month: int, calendar_data: array<int, array<int, array{date: \DateTime, day: int, events: CalendarEventInterface[], is_today: bool}|null>>, events: CalendarEventInterface[]}
     */
    public function buildMonth(int $year, int $month): array
    {
        $start = new \DateTime(sprintf('%04d-%02d-01 00:00:00', $year, $month));
        $end = (clone $start)->modify('last day of this month')->setTime(23, 59, 59);
        $events = $this->withExternalEvents(
            $this->visible($this->eventRepository()->findByMonth($year, $month)),
            $start,
            $end
        );

        return [
            'year' => $year,
            'month' => $month,
            'calendar_data' => $this->buildCalendarGrid($year, $month, $events),
            'events' => $events,
        ];
    }

    /**
     * @return array{week_start: \DateTime, week_end: \DateTime, day_columns: array<int, array{date: \DateTime, is_today: bool, all_day: CalendarEventInterface[], hours: array<int, CalendarEventInterface[]>}>, events: CalendarEventInterface[]}
     */
    public function buildWeek(\DateTimeInterface $date): array
    {
        $start = $this->toDateTime($date)->modify('monday this week')->setTime(0, 0, 0);
        $end = (clone $start)->modify('+6 days')->setTime(23, 59, 59);
        $events = $this->withExternalEvents($this->findStoredEventsBetween($start, $end), $start, $end);

        return [
            'week_start' => $start,
            'week_end' => $end,
            'day_columns' => $this->buildDayColumns($this->daysBetween($start, $end), $events),
            'events' => $events,
        ];
    }

    /**
     * @return array{day_columns: array<int, array{date: \DateTime, is_today: bool, all_day: CalendarEventInterface[], hours: array<int, CalendarEventInterface[]>}>, events: CalendarEventInterface[]}
     */
    public function buildDay(\DateTimeInterface $date): array
    {
        $start = $this->toDateTime($date)->setTime(0, 0, 0);
        $end = (clone $start)->setTime(23, 59, 59);
        $events = $this->withExternalEvents($this->findStoredEventsBetween($start, $end), $start, $end);

        return [
            'day_columns' => $this->buildDayColumns([clone $start], $events),
            'events' => $events,
        ];
    }

    /**
     * Narrows a requested view to an enabled one, else to the default view.
     */
    public function normalizeView(string $view): string
    {
        $enabled = $this->views['enabled'] ?? ['month'];

        if (\in_array($view, $enabled, true)) {
            return $view;
        }

        $default = $this->views['default'] ?? 'month';

        return \in_array($default, $enabled, true) ? $default : ($enabled[0] ?? 'month');
    }

    /**
     * @return string[]
     */
    public function enabledViews(): array
    {
        return $this->views['enabled'] ?? ['month'];
    }

    private function toDateTime(\DateTimeInterface $date): \DateTime
    {
        return \DateTime::createFromInterface($date);
    }

    private function eventRepository(): CalendarEventRepositoryInterface
    {
        $repository = $this->entityManager->getRepository($this->eventClass);

        if (!$repository instanceof CalendarEventRepositoryInterface) {
            throw new \LogicException(sprintf(
                'The repository for event class "%s" must implement "%s".',
                $this->eventClass,
                CalendarEventRepositoryInterface::class
            ));
        }

        return $repository;
    }

    /**
     * The event filter does not apply here: external calendars are configured
     * for the whole application, and private mode refuses them.
     *
     * @param CalendarEventInterface[] $events
     * @return CalendarEventInterface[]
     */
    private function withExternalEvents(array $events, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return $this->externalEvents === null
            ? $events
            : [...$events, ...$this->externalEvents->findBetween($start, $end)];
    }

    /**
     * Fetches the application's own events overlapping [start, end], without
     * those of external calendars.
     *
     * Uses findByDateRange() when the repository implements the optional
     * capability, otherwise falls back to findByMonth() for every covered month
     * (custom repositories implementing only the base interface keep working).
     *
     * @return CalendarEventInterface[]
     */
    public function findStoredEventsBetween(\DateTimeInterface $start, \DateTimeInterface $end): array
    {
        $repository = $this->eventRepository();

        if ($repository instanceof CalendarEventRangeRepositoryInterface) {
            return $this->visible($repository->findByDateRange($start, $end));
        }

        // Fallback: aggregate the covered months then deduplicate by id.
        // buildDayColumns() filters per day afterwards, so the out-of-range
        // events returned by findByMonth() have no effect.
        $cursor = new \DateTime($start->format('Y-m-01'));
        $last = new \DateTime($end->format('Y-m-01'));
        $byId = [];

        while ($cursor <= $last) {
            foreach ($repository->findByMonth((int) $cursor->format('Y'), (int) $cursor->format('m')) as $event) {
                $byId[(int) $event->getId()] = $event;
            }
            $cursor->modify('+1 month');
        }

        return $this->visible(array_values($byId));
    }

    /**
     * @return \DateTime[] one midnight DateTime per day in [start, end]
     */
    private function daysBetween(\DateTimeInterface $start, \DateTimeInterface $end): array
    {
        $days = [];
        $cursor = $this->toDateTime($start)->setTime(0, 0, 0);
        $last = $this->toDateTime($end)->setTime(0, 0, 0);

        while ($cursor <= $last) {
            $days[] = clone $cursor;
            $cursor->modify('+1 day');
        }

        return $days;
    }

    /**
     * Builds the week/day columns, splitting events between "all day" and their
     * starting hour. Dates excluded on an event are dropped for that day.
     *
     * @param \DateTime[] $days
     * @param CalendarEventInterface[] $events
     * @return array<int, array{date: \DateTime, is_today: bool, all_day: CalendarEventInterface[], hours: array<int, CalendarEventInterface[]>}>
     */
    private function buildDayColumns(array $days, array $events): array
    {
        $today = $this->today();
        $columns = [];

        foreach ($days as $day) {
            $dayStart = (clone $day)->setTime(0, 0, 0);
            $dayEnd = (clone $day)->setTime(23, 59, 59);

            $allDay = [];
            $hours = array_fill(0, 24, []);

            foreach ($events as $event) {
                $start = $event->getStartDate();
                $end = $event->getEndDate();

                // Does the event overlap this day?
                if ($end < $dayStart || $start > $dayEnd) {
                    continue;
                }

                // The occurrence was explicitly excluded on this day.
                if ($event->isExcludedDate($day)) {
                    continue;
                }

                if ($event->isAllDay()) {
                    $allDay[] = $event;
                    continue;
                }

                // An event started on a previous day is anchored at midnight.
                $hour = $start < $dayStart ? 0 : (int) $start->format('G');
                $hours[$hour][] = $event;
            }

            $columns[] = [
                'date' => $day,
                'is_today' => $day->format('Y-m-d') === $today,
                'all_day' => $allDay,
                'hours' => $hours,
            ];
        }

        return $columns;
    }

    /**
     * Builds the monthly grid with its events. Dates excluded on an event are
     * dropped from the corresponding cell.
     *
     * @param CalendarEventInterface[] $events
     * @return array<int, array<int, array{date: \DateTime, day: int, events: CalendarEventInterface[], is_today: bool}|null>>
     */
    private function buildCalendarGrid(int $year, int $month, array $events): array
    {
        $firstDay = new \DateTime(sprintf('%d-%02d-01', $year, $month));
        $lastDay = (clone $firstDay)->modify('last day of this month');

        // Weekday of the first day (1=monday, 7=sunday).
        $startDayOfWeek = (int) $firstDay->format('N');
        $daysInMonth = (int) $lastDay->format('d');

        $grid = [];
        $currentDay = 1;
        $today = $this->today();

        $totalCells = $startDayOfWeek - 1 + $daysInMonth;
        $weeks = (int) ceil($totalCells / 7);

        for ($week = 0; $week < $weeks; $week++) {
            $grid[$week] = [];

            for ($day = 0; $day < 7; $day++) {
                $cellPosition = $week * 7 + $day;

                if ($cellPosition < $startDayOfWeek - 1 || $currentDay > $daysInMonth) {
                    $grid[$week][$day] = null;

                    continue;
                }

                $date = new \DateTime(sprintf('%d-%02d-%02d', $year, $month, $currentDay));

                $dayEvents = array_filter($events, function (CalendarEventInterface $event) use ($date) {
                    if ($event->isExcludedDate($date)) {
                        return false;
                    }

                    $eventStart = $event->getStartDate();
                    $eventEnd = $event->getEndDate();

                    return $eventStart->format('Y-m-d') === $date->format('Y-m-d')
                        || $eventEnd->format('Y-m-d') === $date->format('Y-m-d')
                        || ($eventStart < $date && $eventEnd > $date);
                });

                $grid[$week][$day] = [
                    'date' => $date,
                    'day' => $currentDay,
                    'events' => array_values($dayEvents),
                    'is_today' => $date->format('Y-m-d') === $today,
                ];

                $currentDay++;
            }
        }

        return $grid;
    }
}
