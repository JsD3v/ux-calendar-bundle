<?php

namespace JeanSebastienChristophe\CalendarBundle\Security;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventFilterInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Keeps only the events the current user is granted CALENDAR_EVENT_VIEW on.
 *
 * Registered in place of {@see PermissiveEventFilter} when
 * `calendar.security.private` is true, which also makes the voter treat VIEW as
 * an owned attribute — so a user then sees their own events only.
 *
 * This is a display-level filter. Aggregate counts computed in SQL cannot go
 * through it; an application needing per-user aggregates should scope them in
 * its own repository (`calendar.event_class` accepts a custom one).
 */
class VoterEventFilter implements CalendarEventFilterInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    public function filter(array $events): array
    {
        return array_values(array_filter(
            $events,
            fn (CalendarEventInterface $event) => $this->authorizationChecker->isGranted(
                CalendarPermissions::VIEW,
                $event
            )
        ));
    }
}
