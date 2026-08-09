<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Admin;

use JeanSebastienChristophe\CalendarBundle\Admin\CalendarDashboardWidget;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Repository\EventRepository;
use JeanSebastienChristophe\CalendarBundle\Security\EventAccessChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The widget reads the repository directly, bypassing the calendar
 * controllers, so it has to enforce authorization itself.
 */
class CalendarDashboardWidgetTest extends TestCase
{
    private function repository(): EventRepository
    {
        $event = (new Event())
            ->setTitle('Réunion')
            ->setStartDate(new \DateTime('2025-01-15 10:00:00'))
            ->setEndDate(new \DateTime('2025-01-15 11:00:00'));

        $repository = $this->createMock(EventRepository::class);
        $repository->method('findByDay')->willReturn([$event]);
        $repository->method('findByMonth')->willReturn([$event]);
        $repository->method('count')->willReturn(42);

        return $repository;
    }

    private function widget(bool $granted): CalendarDashboardWidget
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn($granted);

        return new CalendarDashboardWidget(
            $this->repository(),
            null,
            new EventAccessChecker($authorizationChecker, enabled: true)
        );
    }

    /**
     * @param array<int, array<int, array{events: mixed[]}|null>> $grid
     */
    private function countEvents(array $grid): int
    {
        $total = 0;

        foreach ($grid as $week) {
            foreach ($week as $cell) {
                $total += $cell === null ? 0 : count($cell['events']);
            }
        }

        return $total;
    }

    public function testStatisticsAreZeroedWhenViewingIsDenied(): void
    {
        $statistics = $this->widget(granted: false)->getStatistics();

        $this->assertSame(
            ['total_events' => 0, 'events_this_month' => 0, 'upcoming_events' => 0, 'events_today' => 0],
            $statistics,
            'a denied user must not learn how many events exist'
        );
    }

    public function testEventListsAreEmptyWhenViewingIsDenied(): void
    {
        $widget = $this->widget(granted: false);

        $this->assertSame([], $widget->getUpcomingEvents());
        $this->assertSame([], $widget->getRecentEvents());
    }

    public function testTheMiniCalendarCarriesNoEventWhenViewingIsDenied(): void
    {
        $this->assertSame(0, $this->countEvents($this->widget(granted: false)->getMonthlyCalendarData(2025, 1)));
    }

    public function testTheMiniCalendarCarriesEventsWhenViewingIsGranted(): void
    {
        $this->assertGreaterThan(0, $this->countEvents($this->widget(granted: true)->getMonthlyCalendarData(2025, 1)));
    }

    /**
     * Applications wiring the widget without a checker — the behaviour before
     * calendar.security existed — must keep working.
     */
    public function testTheWidgetIsPermissiveWithoutAChecker(): void
    {
        $widget = new CalendarDashboardWidget($this->repository());

        $this->assertGreaterThan(0, $this->countEvents($widget->getMonthlyCalendarData(2025, 1)));
        $this->assertSame(42, $widget->getStatistics()['total_events']);
    }
}
