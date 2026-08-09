<?php

namespace JeanSebastienChristophe\CalendarBundle\Security;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventFilterInterface;

/**
 * Default filter: keeps every event.
 *
 * A calendar is shared unless `calendar.security.private` says otherwise, so
 * this is what the bundle wires by default. Having a no-op implementation
 * rather than a nullable dependency keeps the view builder free of a branch it
 * would carry on every call.
 */
class PermissiveEventFilter implements CalendarEventFilterInterface
{
    public function filter(array $events): array
    {
        return array_values($events);
    }
}
