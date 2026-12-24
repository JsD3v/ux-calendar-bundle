<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\ICal;

use JeanSebastienChristophe\CalendarBundle\ICal\ExternalEvent;
use JeanSebastienChristophe\CalendarBundle\ICal\ICalendarParser;
use PHPUnit\Framework\TestCase;

class ICalendarParserTest extends TestCase
{
    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    /**
     * @return ExternalEvent[]
     */
    private function parse(string $events, string $start = '2025-01-01 00:00:00', string $end = '2025-01-31 23:59:59'): array
    {
        $document = "BEGIN:VCALENDAR\nVERSION:2.0\nPRODID:-//Google Inc//Google Calendar 70.9054//EN\n$events\nEND:VCALENDAR\n";

        return (new ICalendarParser())->parse(
            str_replace("\n", "\r\n", $document),
            'google',
            '#0b8043',
            new \DateTime($start),
            new \DateTime($end)
        );
    }

    public function testATimedEventIsConvertedToTheApplicationTimezone(): void
    {
        [$event] = $this->parse("BEGIN:VEVENT\nUID:a\nDTSTART:20250115T090000Z\nDTEND:20250115T100000Z\nSUMMARY:Point\\, hebdo\nEND:VEVENT");

        $this->assertSame('Point, hebdo', $event->getTitle());
        $this->assertSame('2025-01-15 10:00', $event->getStartDate()->format('Y-m-d H:i'));
        $this->assertSame('2025-01-15 11:00', $event->getEndDate()->format('Y-m-d H:i'));
        $this->assertSame('#0b8043', $event->getColor());
        $this->assertNull($event->getId());
    }

    /**
     * iCalendar ends are exclusive: this event covers the 15th and the 16th.
     */
    public function testAnAllDayEventDoesNotSpillOverTheNextDay(): void
    {
        [$event] = $this->parse("BEGIN:VEVENT\nUID:a\nDTSTART;VALUE=DATE:20250115\nDTEND;VALUE=DATE:20250117\nSUMMARY:Salon\nEND:VEVENT");

        $this->assertTrue($event->isAllDay());
        $this->assertSame('2025-01-15', $event->getStartDate()->format('Y-m-d'));
        $this->assertSame('2025-01-16', $event->getEndDate()->format('Y-m-d'));
    }

    /**
     * Weekly from before the range, one occurrence deleted, one moved.
     */
    public function testARecurringEventIsExpanded(): void
    {
        $events = $this->parse(
            "BEGIN:VEVENT\nUID:w\nDTSTART;TZID=Europe/Paris:20241204T100000\nDTEND;TZID=Europe/Paris:20241204T110000\n"
            . "RRULE:FREQ=WEEKLY\nEXDATE;TZID=Europe/Paris:20250108T100000\nSUMMARY:Hebdo\nEND:VEVENT\n"
            . "BEGIN:VEVENT\nUID:w\nRECURRENCE-ID;TZID=Europe/Paris:20250115T100000\nDTSTART;TZID=Europe/Paris:20250116T140000\n"
            . "DTEND;TZID=Europe/Paris:20250116T150000\nSUMMARY:Hebdo décalé\nEND:VEVENT"
        );

        $this->assertSame(
            ['2025-01-01 10:00', '2025-01-16 14:00', '2025-01-22 10:00', '2025-01-29 10:00'],
            array_map(static fn (ExternalEvent $e) => $e->getStartDate()->format('Y-m-d H:i'), $events)
        );
        $this->assertSame('Hebdo décalé', $events[1]->getTitle());
        $this->assertCount(4, array_unique(array_map(static fn (ExternalEvent $e) => $e->getExternalReference(), $events)));
    }

    public function testCancelledAndOutOfRangeEventsAreIgnored(): void
    {
        $this->assertSame([], $this->parse(
            "BEGIN:VEVENT\nUID:a\nDTSTART:20250115T090000Z\nSTATUS:CANCELLED\nSUMMARY:Annulé\nEND:VEVENT\n"
            . "BEGIN:VEVENT\nUID:b\nDTSTART:20250201T090000Z\nDTEND:20250201T100000Z\nSUMMARY:Février\nEND:VEVENT"
        ));
    }

    /**
     * The library gives up after 3500 occurrences. That must cost one event,
     * not the calendar.
     */
    public function testAnUnreadableEventDoesNotHideTheOthers(): void
    {
        $events = $this->parse(
            "BEGIN:VEVENT\nUID:bomb\nDTSTART:20000101T000000Z\nRRULE:FREQ=HOURLY\nSUMMARY:Bombe\nEND:VEVENT\n"
            . "BEGIN:VEVENT\nUID:broken\nDTSTART:pas-une-date\nSUMMARY:Cassé\nEND:VEVENT\n"
            . "BEGIN:VEVENT\nUID:ok\nDTSTART:20250115T090000Z\nDURATION:PT30M\nSUMMARY:Sain\nEND:VEVENT"
        );

        $this->assertCount(1, $events);
        $this->assertSame('Sain', $events[0]->getTitle());
        $this->assertSame('10:30', $events[0]->getEndDate()->format('H:i'));
    }

    public function testExternalEventsAreReadOnly(): void
    {
        [$event] = $this->parse("BEGIN:VEVENT\nUID:a\nDTSTART:20250115T090000Z\nSUMMARY:X\nEND:VEVENT");

        $this->expectException(\LogicException::class);
        $event->setTitle('Y');
    }
}
