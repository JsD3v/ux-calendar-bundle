<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\ICal;

use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\ICal\ICalendarExporter;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;

class ICalendarExporterTest extends TestCase
{
    private function event(string $title, string $start, string $end, bool $allDay = false): Event
    {
        $event = (new Event())->setTitle($title)->setAllDay($allDay)
            ->setStartDate(new \DateTime($start))->setEndDate(new \DateTime($end));
        (new \ReflectionProperty(Event::class, 'id'))->setValue($event, 7);

        return $event;
    }

    private function export(Event $event): VCalendar
    {
        $calendar = Reader::read((new ICalendarExporter())->export([$event], 'Équipe', 'example.org'));
        $this->assertInstanceOf(VCalendar::class, $calendar);
        $this->assertSame([], array_column($calendar->validate(), 'message'));

        return $calendar;
    }

    public function testATimedEventIsPublishedInUtc(): void
    {
        $calendar = $this->export(
            $this->event("Réunion, A; B\nEND:VEVENT", '2025-07-15 10:00 Europe/Paris', '2025-07-15 11:00 Europe/Paris')
        );

        $this->assertCount(1, $calendar->select('VEVENT'), 'a title must not be able to inject content');
        $this->assertSame('20250715T080000Z', (string) $calendar->VEVENT->DTSTART);
        $this->assertSame('20250715T090000Z', (string) $calendar->VEVENT->DTEND);
        $this->assertSame("Réunion, A; B\nEND:VEVENT", (string) $calendar->VEVENT->SUMMARY);
        $this->assertSame('event-7@example.org', (string) $calendar->VEVENT->UID);
        $this->assertSame('Équipe', (string) $calendar->{'X-WR-CALNAME'});
    }

    /**
     * An excluded date splits the event; ends are exclusive in iCalendar.
     */
    public function testAnExcludedDateSplitsAnAllDayEvent(): void
    {
        $event = $this->event('Salon', '2025-01-13 00:00', '2025-01-17 23:59:59', true)
            ->excludeDate(new \DateTime('2025-01-15'));

        $ranges = [];
        foreach ($this->export($event)->select('VEVENT') as $component) {
            $ranges[(string) $component->UID] = $component->DTSTART . '/' . $component->DTEND;
        }

        $this->assertSame([
            'event-7@example.org' => '20250113/20250115',
            'event-7-1@example.org' => '20250116/20250118',
        ], $ranges);
    }
}
