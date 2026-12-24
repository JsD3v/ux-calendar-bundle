<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use JeanSebastienChristophe\CalendarBundle\Admin\CalendarDashboardWidget;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventFilterInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Repository\EventRepository;

/**
 * The widget lists against a real database: limiting and filtering interact.
 */
class DashboardWidgetTest extends FunctionalTestCase
{
    /**
     * The limit used to be applied in SQL, before the filter: a user whose
     * events came after someone else's was shown an empty list.
     */
    public function testTheLimitAppliesToTheVisibleEvents(): void
    {
        $this->browser();

        foreach (range(1, 120) as $day) {
            $this->persistEvent('hidden', "+$day days", "+$day days 1 hour");
        }
        foreach (range(121, 123) as $day) {
            $this->persistEvent('mine', "+$day days", "+$day days 1 hour");
        }

        $filter = new class implements CalendarEventFilterInterface {
            public function filter(array $events): array
            {
                return array_values(array_filter(
                    $events,
                    static fn (CalendarEventInterface $event) => $event->getTitle() === 'mine'
                ));
            }
        };
        $repository = $this->entityManager()->getRepository(Event::class);
        $this->assertInstanceOf(EventRepository::class, $repository);

        $this->assertCount(2, (new CalendarDashboardWidget($repository, filter: $filter))->getUpcomingEvents(2));
        $this->assertCount(3, (new CalendarDashboardWidget($repository, filter: $filter))->getUpcomingEvents(5));
        $this->assertCount(5, (new CalendarDashboardWidget($repository))->getUpcomingEvents(5));
    }
}
