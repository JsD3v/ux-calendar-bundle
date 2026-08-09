<?php

namespace JeanSebastienChristophe\CalendarBundle\Serializer;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventNormalizerInterface;

/**
 * Default event payload: the fields guaranteed by CalendarEventInterface.
 *
 * Dates are serialized as RFC 3339 strings including the offset, so a client
 * never has to guess the server timezone.
 */
class CalendarEventNormalizer implements CalendarEventNormalizerInterface
{
    public function normalize(CalendarEventInterface $event): array
    {
        return [
            'id' => $event->getId(),
            'title' => $event->getTitle(),
            'description' => $event->getDescription(),
            'start' => $event->getStartDate()?->format(\DateTimeInterface::ATOM),
            'end' => $event->getEndDate()?->format(\DateTimeInterface::ATOM),
            'allDay' => $event->isAllDay(),
            'color' => $event->getColor(),
        ];
    }
}
