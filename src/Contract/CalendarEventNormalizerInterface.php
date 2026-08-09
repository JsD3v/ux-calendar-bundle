<?php

namespace JeanSebastienChristophe\CalendarBundle\Contract;

/**
 * Turns an event into the payload exposed by the JSON API.
 *
 * Decorate or replace the default implementation to expose your own fields:
 *
 *     services:
 *         App\Calendar\MyEventNormalizer:
 *             decorates: JeanSebastienChristophe\CalendarBundle\Serializer\CalendarEventNormalizer
 */
interface CalendarEventNormalizerInterface
{
    /**
     * @return array<string, mixed>
     */
    public function normalize(CalendarEventInterface $event): array;
}
