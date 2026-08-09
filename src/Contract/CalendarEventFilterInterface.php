<?php

namespace JeanSebastienChristophe\CalendarBundle\Contract;

/**
 * Narrows a list of events to the ones the current context may see.
 *
 * The default wiring performs no filtering at all: a calendar is shared, and
 * {@see CalendarEventOwnerInterface} gates writing only. Setting
 * `calendar.security.private` to true swaps in a voter-backed implementation,
 * turning the calendar into a per-user one.
 *
 * Implement it yourself and alias this interface to filter on something else
 * (a team, a tenant) without touching the view builder.
 */
interface CalendarEventFilterInterface
{
    /**
     * @param CalendarEventInterface[] $events
     * @return CalendarEventInterface[] a list, re-indexed from 0
     */
    public function filter(array $events): array;
}
