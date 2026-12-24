<?php

namespace JeanSebastienChristophe\CalendarBundle\Contract;

use JeanSebastienChristophe\CalendarBundle\ICal\ExternalEvent;

/**
 * Supplies read-only events that do not live in the application's database.
 *
 * The bundle ships an iCalendar implementation, enabled by configuring
 * `calendar.ical.sources`.
 */
interface ExternalEventProviderInterface
{
    /**
     * Returns the events overlapping the given (inclusive) datetime range.
     *
     * Implementations must not throw when a remote source is unavailable: a
     * third party being down is no reason for the calendar to be.
     *
     * @return ExternalEvent[]
     */
    public function findBetween(\DateTimeInterface $start, \DateTimeInterface $end): array;
}
