<?php

namespace JeanSebastienChristophe\CalendarBundle\Contract;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Optional capability interface enabling per-owner authorization.
 *
 * Implement it on your event entity to restrict editing and deleting to the
 * user who owns the event. Events that do not implement it are treated as
 * shared: the role requirements configured under `calendar.security.roles`
 * still apply, but no ownership check is performed.
 *
 * Ownership deliberately does not gate reading — a calendar is commonly shared
 * for viewing while staying writable only by its owner.
 *
 * @see \JeanSebastienChristophe\CalendarBundle\Security\CalendarEventVoter
 */
interface CalendarEventOwnerInterface
{
    /**
     * The user owning this event, or null when it belongs to nobody in
     * particular (such an event is never editable under `owner_only`).
     */
    public function getOwner(): ?UserInterface;
}
