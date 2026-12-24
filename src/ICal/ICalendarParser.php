<?php

namespace JeanSebastienChristophe\CalendarBundle\ICal;

use Psr\Log\LoggerInterface;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Property\ICalendar\DateTime as DateTimeProperty;
use Sabre\VObject\Property\ICalendar\Duration;
use Sabre\VObject\Reader;

/**
 * Turns an iCalendar document into the events overlapping a range, recurring
 * events expanded into their occurrences.
 */
class ICalendarParser
{
    public function __construct(private readonly ?LoggerInterface $logger = null)
    {
    }

    /**
     * Dates come back in PHP's default timezone, the one Doctrine hydrates the
     * application's own events in: both must agree to share a grid.
     *
     * @return ExternalEvent[]
     *
     * @throws \Throwable when the document as a whole cannot be read
     */
    public function parse(
        string $contents,
        string $source,
        ?string $color,
        \DateTimeInterface $start,
        \DateTimeInterface $end,
    ): array {
        $calendar = Reader::read($contents, Reader::OPTION_FORGIVING | Reader::OPTION_IGNORE_INVALID_LINES);

        if (!$calendar instanceof VCalendar) {
            throw new \UnexpectedValueException('The document is not an iCalendar.');
        }

        $timezone = new \DateTimeZone(date_default_timezone_get());

        // All-day dates carry no timezone, so expand a little wider and let
        // the exact overlap check below decide.
        $from = \DateTimeImmutable::createFromInterface($start)->modify('-1 day');
        $to = \DateTimeImmutable::createFromInterface($end)->modify('+1 day');
        $events = [];

        foreach ($this->splitByUid($calendar) as $single) {
            try {
                foreach ($single->expand($from, $to, $timezone)->select('VEVENT') as $component) {
                    if (!$component instanceof VEvent) {
                        continue;
                    }

                    $event = $this->toEvent($component, $source, $color, $timezone);

                    if ($event !== null && $event->getEndDate() >= $start && $event->getStartDate() <= $end) {
                        $events[] = $event;
                    }
                }
            } catch (\Throwable $e) {
                // One malformed or endlessly recurring event must not take the
                // rest of the calendar with it.
                $this->logger?->warning('Skipped an unreadable event of the external calendar "{source}".', [
                    'source' => $source,
                    'error' => $e::class,
                ]);
            }
        }

        usort($events, static fn (ExternalEvent $a, ExternalEvent $b) => $a->getStartDate() <=> $b->getStartDate());

        return $events;
    }

    /**
     * One calendar per UID. A recurring event and its modified occurrences
     * share a UID, and must stay together to be expanded.
     *
     * @return VCalendar[]
     */
    private function splitByUid(VCalendar $calendar): array
    {
        $timezones = $calendar->select('VTIMEZONE');
        $calendars = [];

        foreach ($calendar->select('VEVENT') as $index => $event) {
            $uid = isset($event->UID) ? 'uid:' . $event->UID : 'index:' . $index;

            if (!isset($calendars[$uid])) {
                $calendars[$uid] = new VCalendar();
                foreach ($timezones as $timezone) {
                    $calendars[$uid]->add(clone $timezone);
                }
            }

            $calendars[$uid]->add(clone $event);
        }

        return array_values($calendars);
    }

    private function toEvent(VEvent $component, string $source, ?string $color, \DateTimeZone $timezone): ?ExternalEvent
    {
        $dtStart = $component->DTSTART ?? null;

        if (!$dtStart instanceof DateTimeProperty || strtoupper((string) ($component->STATUS ?? '')) === 'CANCELLED') {
            return null;
        }

        $start = $dtStart->getDateTime($timezone)?->setTimezone($timezone);

        if ($start === null) {
            return null;
        }

        $allDay = !$dtStart->hasTime();
        $dtEnd = $component->DTEND ?? null;
        $duration = $component->DURATION ?? null;

        $end = match (true) {
            $dtEnd instanceof DateTimeProperty => $dtEnd->getDateTime($timezone)?->setTimezone($timezone),
            $duration instanceof Duration => $start->add($duration->getDateInterval()),
            default => null,
        } ?? ($allDay ? $start->modify('+1 day') : $start);

        // An iCalendar end date is exclusive; the grids treat theirs as
        // inclusive and would show an all-day event one day too many.
        if ($allDay) {
            $end = $end->modify('-1 second');
        }

        if ($end < $start) {
            $end = $start;
        }

        $description = trim((string) ($component->DESCRIPTION ?? ''));

        return new ExternalEvent(
            $source,
            (string) ($component->UID ?? $component->SUMMARY ?? ''),
            trim((string) ($component->SUMMARY ?? '')),
            $start,
            $end,
            $allDay,
            $description === '' ? null : $description,
            $color,
        );
    }
}
