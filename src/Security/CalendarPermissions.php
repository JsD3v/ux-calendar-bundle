<?php

namespace JeanSebastienChristophe\CalendarBundle\Security;

/**
 * The authorization attributes voted on by {@see CalendarEventVoter}.
 *
 * They live in their own class, free of any Security component dependency, so
 * the DI extension and the controllers can name them without loading the voter
 * — which extends a Security class and must stay unreachable in applications
 * installed without symfony/security-core.
 */
final class CalendarPermissions
{
    public const VIEW = 'CALENDAR_EVENT_VIEW';
    public const CREATE = 'CALENDAR_EVENT_CREATE';
    public const EDIT = 'CALENDAR_EVENT_EDIT';
    public const DELETE = 'CALENDAR_EVENT_DELETE';

    public const ALL = [self::VIEW, self::CREATE, self::EDIT, self::DELETE];

    private function __construct()
    {
    }
}
