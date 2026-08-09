<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Service;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventFilterInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventRangeRepositoryInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventRepositoryInterface;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Service\CalendarViewBuilder;
use PHPUnit\Framework\TestCase;

/**
 * The grid/column tests used to live in CalendarControllerTest and reached the
 * private methods through reflection. The logic now belongs to
 * CalendarViewBuilder and is exercised through its public API.
 */
class CalendarViewBuilderTest extends TestCase
{
    /**
     * @param CalendarEventInterface[] $events
     */
    private function builder(
        array $events = [],
        bool $withRangeSupport = true,
        ?CalendarEventFilterInterface $filter = null,
        ?string $timezone = null,
    ): CalendarViewBuilder {
        $class = $withRangeSupport ? InMemoryRangeEventRepository::class : InMemoryEventRepository::class;

        // EntityManagerInterface::getRepository() is typed EntityRepository, so
        // the doubles must extend it; its constructor needs a real EntityManager,
        // hence the bypass.
        $repository = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $repository->setEvents($events);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return new CalendarViewBuilder(
            $entityManager,
            Event::class,
            ['enabled' => ['month', 'week', 'day'], 'default' => 'month'],
            $filter,
            $timezone
        );
    }

    private function event(string $title, string $start, string $end, bool $allDay = false): Event
    {
        return (new Event())
            ->setTitle($title)
            ->setStartDate(new \DateTime($start))
            ->setEndDate(new \DateTime($end))
            ->setAllDay($allDay);
    }

    // --- Day / week columns -------------------------------------------------

    public function testDayColumnsSeparateAllDayAndHourlyEvents(): void
    {
        $timed = $this->event('Réunion', '2025-01-15 14:30:00', '2025-01-15 15:30:00');
        $allDay = $this->event('Congé', '2025-01-15 00:00:00', '2025-01-15 23:59:59', true);

        $model = $this->builder([$timed, $allDay])->buildDay(new \DateTime('2025-01-15'));
        $column = $model['day_columns'][0];

        $this->assertCount(1, $model['day_columns']);
        // The timed event is filed under its starting hour (14:00).
        $this->assertSame([$timed], $column['hours'][14]);
        $this->assertSame([], $column['hours'][13]);
        // The all-day event is kept apart.
        $this->assertSame([$allDay], $column['all_day']);
    }

    public function testDayColumnsAnchorAnEventStartedBeforeTheDayAtMidnight(): void
    {
        $spanning = $this->event('Conférence', '2025-01-14 18:00:00', '2025-01-15 10:00:00');

        $model = $this->builder([$spanning])->buildDay(new \DateTime('2025-01-15'));

        // Started the day before: anchored at midnight on the current day.
        $this->assertSame([$spanning], $model['day_columns'][0]['hours'][0]);
    }

    public function testWeekSpansMondayToSunday(): void
    {
        // 2025-01-15 is a Wednesday.
        $model = $this->builder()->buildWeek(new \DateTime('2025-01-15'));

        $this->assertSame('2025-01-13', $model['week_start']->format('Y-m-d'));
        $this->assertSame('2025-01-19', $model['week_end']->format('Y-m-d'));
        $this->assertCount(7, $model['day_columns']);
    }

    public function testWeekFallsBackToFindByMonthWithoutRangeSupport(): void
    {
        $event = $this->event('Réunion', '2025-01-15 09:00:00', '2025-01-15 10:00:00');

        $model = $this->builder([$event], withRangeSupport: false)->buildWeek(new \DateTime('2025-01-15'));

        $wednesday = $model['day_columns'][2];
        $this->assertSame('2025-01-15', $wednesday['date']->format('Y-m-d'));
        $this->assertSame([$event], $wednesday['hours'][9]);
    }

    // --- Month grid ---------------------------------------------------------

    public function testMonthGridHasSevenDaysPerWeekAndAPlausibleWeekCount(): void
    {
        $grid = $this->builder()->buildMonth(2025, 1)['calendar_data'];

        $this->assertGreaterThanOrEqual(4, count($grid));
        $this->assertLessThanOrEqual(6, count($grid));

        foreach ($grid as $week) {
            $this->assertCount(7, $week);
        }
    }

    public function testMonthGridPlacesFirstAndLastDayCorrectly(): void
    {
        // January 2025 starts on a Wednesday (index 2) and has 31 days.
        $grid = $this->builder()->buildMonth(2025, 1)['calendar_data'];

        $this->assertNull($grid[0][0]);
        $this->assertNull($grid[0][1]);
        $this->assertSame(1, $grid[0][2]['day']);
        $this->assertSame('2025-01-01', $grid[0][2]['date']->format('Y-m-d'));

        $lastCell = null;
        foreach ($grid as $week) {
            foreach ($week as $cell) {
                if ($cell !== null) {
                    $lastCell = $cell;
                }
            }
        }

        $this->assertSame(31, $lastCell['day']);
    }

    public function testMonthGridHandlesLeapAndNonLeapFebruary(): void
    {
        $days = static function (array $grid): array {
            $out = [];
            foreach ($grid as $week) {
                foreach ($week as $cell) {
                    if ($cell !== null) {
                        $out[] = $cell['day'];
                    }
                }
            }

            return $out;
        };

        $this->assertSame(range(1, 29), $days($this->builder()->buildMonth(2024, 2)['calendar_data']));
        $this->assertSame(range(1, 28), $days($this->builder()->buildMonth(2025, 2)['calendar_data']));
    }

    public function testMonthGridMarksToday(): void
    {
        $today = new \DateTime('today');
        $grid = $this->builder()->buildMonth((int) $today->format('Y'), (int) $today->format('m'))['calendar_data'];

        $marked = [];
        foreach ($grid as $week) {
            foreach ($week as $cell) {
                if ($cell !== null && $cell['is_today']) {
                    $marked[] = $cell['date']->format('Y-m-d');
                }
            }
        }

        $this->assertSame([$today->format('Y-m-d')], $marked);
    }

    public function testMonthGridIncludesEventsOnTheirDayWithAnIndexedArray(): void
    {
        $event = $this->event('Réunion', '2025-01-15 10:00:00', '2025-01-15 11:00:00');

        $grid = $this->builder([$event])->buildMonth(2025, 1)['calendar_data'];

        $cell = $this->cellFor($grid, '2025-01-15');
        $this->assertSame([$event], $cell['events']);
        $this->assertSame([0], array_keys($cell['events']), 'events must stay a list, not a filtered map');
    }

    public function testMonthGridSpreadsAMultiDayEventOverEveryCoveredDay(): void
    {
        $event = $this->event('Salon', '2025-01-14 09:00:00', '2025-01-16 18:00:00');

        $grid = $this->builder([$event])->buildMonth(2025, 1)['calendar_data'];

        foreach (['2025-01-14', '2025-01-15', '2025-01-16'] as $day) {
            $this->assertSame([$event], $this->cellFor($grid, $day)['events'], $day);
        }

        $this->assertSame([], $this->cellFor($grid, '2025-01-17')['events']);
    }

    // --- Excluded dates -----------------------------------------------------

    /**
     * Regression: excluded dates used to be filtered in the Twig templates
     * only, so any non-Twig consumer (a JSON endpoint, an application's own
     * controller) received occurrences the user had explicitly removed.
     */
    public function testMonthGridDropsAnExcludedDate(): void
    {
        $event = $this->event('Salon', '2025-01-14 09:00:00', '2025-01-16 18:00:00');
        $event->excludeDate(new \DateTime('2025-01-15'));

        $grid = $this->builder([$event])->buildMonth(2025, 1)['calendar_data'];

        $this->assertSame([$event], $this->cellFor($grid, '2025-01-14')['events']);
        $this->assertSame([], $this->cellFor($grid, '2025-01-15')['events'], 'the excluded day must be empty');
        $this->assertSame([$event], $this->cellFor($grid, '2025-01-16')['events']);
    }

    public function testDayColumnsDropAnExcludedDate(): void
    {
        $timed = $this->event('Réunion', '2025-01-15 14:30:00', '2025-01-15 15:30:00');
        $timed->excludeDate(new \DateTime('2025-01-15'));

        $allDay = $this->event('Congé', '2025-01-15 00:00:00', '2025-01-15 23:59:59', true);
        $allDay->excludeDate(new \DateTime('2025-01-15'));

        $column = $this->builder([$timed, $allDay])->buildDay(new \DateTime('2025-01-15'))['day_columns'][0];

        $this->assertSame([], $column['hours'][14]);
        $this->assertSame([], $column['all_day']);
    }

    public function testExclusionOnlyAffectsTheExcludedDay(): void
    {
        $event = $this->event('Stand-up', '2025-01-14 09:00:00', '2025-01-16 09:30:00');
        $event->excludeDate(new \DateTime('2025-01-15'));

        $columns = $this->builder([$event])->buildWeek(new \DateTime('2025-01-15'))['day_columns'];

        $byDate = [];
        foreach ($columns as $column) {
            $byDate[$column['date']->format('Y-m-d')] = $column;
        }

        $this->assertSame([$event], $byDate['2025-01-14']['hours'][9]);
        $this->assertSame([], $byDate['2025-01-15']['hours'][0]);
        $this->assertSame([$event], $byDate['2025-01-16']['hours'][0]);
    }

    // --- Event filter (private calendars) -----------------------------------

    public function testTheFilterNarrowsEveryView(): void
    {
        $mine = $this->event('Mien', '2025-01-15 10:00:00', '2025-01-15 11:00:00');
        $theirs = $this->event('Autre', '2025-01-15 14:00:00', '2025-01-15 15:00:00');

        // Stands in for the voter-backed filter.
        $filter = new class($mine) implements CalendarEventFilterInterface {
            public function __construct(private readonly Event $allowed)
            {
            }

            public function filter(array $events): array
            {
                return array_values(array_filter($events, fn ($event) => $event === $this->allowed));
            }
        };

        $builder = $this->builder([$mine, $theirs], filter: $filter);

        $this->assertSame([$mine], $builder->buildMonth(2025, 1)['events']);
        $this->assertSame([$mine], $builder->buildDay(new \DateTime('2025-01-15'))['events']);
        $this->assertSame([$mine], $builder->buildWeek(new \DateTime('2025-01-15'))['events']);

        // The grid must not reference the filtered-out event either.
        $cell = $this->cellFor($builder->buildMonth(2025, 1)['calendar_data'], '2025-01-15');
        $this->assertSame([$mine], $cell['events']);
    }

    public function testTheFilterAlsoAppliesToTheFindByMonthFallback(): void
    {
        $event = $this->event('Réunion', '2025-01-15 09:00:00', '2025-01-15 10:00:00');

        $denyAll = new class implements CalendarEventFilterInterface {
            public function filter(array $events): array
            {
                return [];
            }
        };

        $model = $this->builder([$event], withRangeSupport: false, filter: $denyAll)
            ->buildWeek(new \DateTime('2025-01-15'));

        $this->assertSame([], $model['events'], 'the fallback path must be filtered too');
    }

    // --- Timezone -----------------------------------------------------------

    /**
     * Regression: "today" used to be computed from the server default, so a
     * JSON consumer in another zone saw the wrong day highlighted.
     *
     * The two zones are 25 hours apart, so at any instant at least one of them
     * is on a different calendar day than the test machine — an implementation
     * reading the server default cannot pass both.
     */
    public function testTodayIsResolvedInTheConfiguredTimezone(): void
    {
        $zones = ['Pacific/Kiritimati', 'Pacific/Midway'];
        $serverToday = (new \DateTime('today'))->format('Y-m-d');
        $differed = false;

        foreach ($zones as $zone) {
            $there = new \DateTime('now', new \DateTimeZone($zone));
            $expected = $there->format('Y-m-d');
            $differed = $differed || $expected !== $serverToday;

            $grid = $this->builder(timezone: $zone)
                ->buildMonth((int) $there->format('Y'), (int) $there->format('m'))['calendar_data'];

            $marked = [];
            foreach ($grid as $week) {
                foreach ($week as $cell) {
                    if ($cell !== null && $cell['is_today']) {
                        $marked[] = $cell['date']->format('Y-m-d');
                    }
                }
            }

            $this->assertSame([$expected], $marked, $zone);
        }

        $this->assertTrue($differed, 'the fixture must exercise a zone that differs from the server');
    }

    public function testDayColumnsUseTheConfiguredTimezoneForToday(): void
    {
        foreach (['Pacific/Kiritimati', 'Pacific/Midway'] as $zone) {
            $there = new \DateTime('now', new \DateTimeZone($zone));

            $column = $this->builder(timezone: $zone)->buildDay($there)['day_columns'][0];

            $this->assertTrue($column['is_today'], $zone);
        }
    }

    // --- View normalization -------------------------------------------------

    public function testNormalizeViewFallsBackToTheDefaultView(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $builder = new CalendarViewBuilder(
            $entityManager,
            Event::class,
            ['enabled' => ['month', 'week'], 'default' => 'week']
        );

        $this->assertSame('week', $builder->normalizeView('week'));
        $this->assertSame('week', $builder->normalizeView('day'), 'a disabled view falls back to the default');
        $this->assertSame(['month', 'week'], $builder->enabledViews());
    }

    public function testNormalizeViewFallsBackToTheFirstEnabledViewWhenTheDefaultIsDisabled(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $builder = new CalendarViewBuilder(
            $entityManager,
            Event::class,
            ['enabled' => ['day'], 'default' => 'month']
        );

        $this->assertSame('day', $builder->normalizeView('week'));
    }

    public function testBuildDispatchesOnTheNormalizedView(): void
    {
        $builder = $this->builder();

        $this->assertArrayHasKey('calendar_data', $builder->build('month', new \DateTime('2025-01-15')));
        $this->assertArrayHasKey('week_start', $builder->build('week', new \DateTime('2025-01-15')));

        $day = $builder->build('day', new \DateTime('2025-01-15'));
        $this->assertArrayHasKey('day_columns', $day);
        $this->assertArrayNotHasKey('week_start', $day);
    }

    public function testBuildAcceptsAnImmutableDate(): void
    {
        $model = $this->builder()->build('week', new \DateTimeImmutable('2025-01-15'));

        $this->assertSame('2025-01-13', $model['week_start']->format('Y-m-d'));
    }

    public function testRepositoryNotImplementingTheContractIsRejected(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn(
            $this->createMock(EntityRepository::class)
        );

        $builder = new CalendarViewBuilder($entityManager, Event::class);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageMatches('/must implement/');

        $builder->buildMonth(2025, 1);
    }

    /**
     * @param array<int, array<int, array{date: \DateTime, day: int, events: CalendarEventInterface[], is_today: bool}|null>> $grid
     * @return array{date: \DateTime, day: int, events: CalendarEventInterface[], is_today: bool}
     */
    private function cellFor(array $grid, string $date): array
    {
        foreach ($grid as $week) {
            foreach ($week as $cell) {
                if ($cell !== null && $cell['date']->format('Y-m-d') === $date) {
                    return $cell;
                }
            }
        }

        $this->fail(sprintf('No cell found for %s', $date));
    }
}

/**
 * Repository implementing only the base contract, to exercise the
 * findByMonth() fallback.
 */
class InMemoryEventRepository extends EntityRepository implements CalendarEventRepositoryInterface
{
    /** @var CalendarEventInterface[] */
    protected array $events = [];

    /**
     * @param CalendarEventInterface[] $events
     */
    public function setEvents(array $events): void
    {
        $this->events = $events;
    }

    public function findByMonth(int $year, int $month): array
    {
        $prefix = sprintf('%d-%02d', $year, $month);

        return array_values(array_filter(
            $this->events,
            static fn (CalendarEventInterface $event) => $event->getStartDate()->format('Y-m') === $prefix
                || $event->getEndDate()->format('Y-m') === $prefix
        ));
    }
}

class InMemoryRangeEventRepository extends InMemoryEventRepository implements CalendarEventRangeRepositoryInterface
{
    public function findByDateRange(\DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return array_values(array_filter(
            $this->events,
            static fn (CalendarEventInterface $event) => $event->getEndDate() >= $start
                && $event->getStartDate() <= $end
        ));
    }
}
