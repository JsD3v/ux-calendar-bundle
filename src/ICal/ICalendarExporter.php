<?php

namespace JeanSebastienChristophe\CalendarBundle\ICal;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use Sabre\VObject\Component\VCalendar;

/**
 * Serializes calendar events to iCalendar (RFC 5545).
 */
class ICalendarExporter
{
    /**
     * @param CalendarEventInterface[] $events
     * @param string $domain makes the UIDs globally unique, as the RFC asks
     */
    public function export(array $events, string $name, string $domain): string
    {
        $calendar = new VCalendar([
            'PRODID' => '-//ux-calendar-bundle//EN',
            'X-WR-CALNAME' => $name,
        ]);

        foreach ($events as $event) {
            foreach ($this->segments($event) as $index => [$start, $end]) {
                $uid = 'event-' . $event->getId() . ($index === 0 ? '' : '-' . $index) . '@' . $domain;
                $this->add($calendar, $event, $uid, $start, $end);
            }
        }

        return $calendar->serialize();
    }

    /**
     * Excluding a date punches a hole in a multi-day event. iCalendar has no
     * such notion outside of recurring events, so the event is published as
     * the contiguous stretches that remain.
     *
     * @return list<array{\DateTimeImmutable, \DateTimeImmutable}>
     */
    private function segments(CalendarEventInterface $event): array
    {
        if ($event->getStartDate() === null || $event->getEndDate() === null) {
            return [];
        }

        $start = \DateTimeImmutable::createFromInterface($event->getStartDate());
        $end = \DateTimeImmutable::createFromInterface($event->getEndDate());

        if ($event->getExcludedDates() === []) {
            return [[$start, $end]];
        }

        $segments = [];
        $segmentStart = $start;
        $lastDay = $end->setTime(0, 0);

        for ($day = $start->setTime(0, 0); $day <= $lastDay; $day = $day->modify('+1 day')) {
            if (!$event->isExcludedDate($day)) {
                continue;
            }

            if ($segmentStart < $day) {
                // Midnight for a timed event; for an all-day one the end is
                // the last included day.
                $segments[] = [$segmentStart, $event->isAllDay() ? $day->modify('-1 day') : $day];
            }

            $segmentStart = $day->modify('+1 day');
        }

        if ($segmentStart <= $end) {
            $segments[] = [$segmentStart, $end];
        }

        return $segments;
    }

    private function add(VCalendar $calendar, CalendarEventInterface $event, string $uid, \DateTimeImmutable $start, \DateTimeImmutable $end): void
    {
        $utc = new \DateTimeZone('UTC');
        $updatedAt = \DateTimeImmutable::createFromInterface($event->getUpdatedAt())->setTimezone($utc);

        // Passing defaults: false keeps the library from adding its own UID
        // and DTSTAMP, which would change on every request.
        $component = $calendar->createComponent('VEVENT', null, false);
        $component->add('UID', $uid);
        $component->add('DTSTAMP', $updatedAt);
        $component->add('LAST-MODIFIED', $updatedAt);
        $component->add('SUMMARY', (string) $event->getTitle());

        if ($event->isAllDay()) {
            // The end date is exclusive in iCalendar.
            $component->add('DTSTART', $start->format('Ymd'), ['VALUE' => 'DATE']);
            $component->add('DTEND', $end->modify('+1 day')->format('Ymd'), ['VALUE' => 'DATE']);
        } else {
            $component->add('DTSTART', $start->setTimezone($utc));
            $component->add('DTEND', $end->setTimezone($utc));
        }

        if (($description = (string) $event->getDescription()) !== '') {
            $component->add('DESCRIPTION', $description);
        }

        $calendar->add($component);
    }
}
