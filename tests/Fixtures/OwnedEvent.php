<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Fixtures;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventOwnerInterface;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Event opting into per-owner authorization.
 */
class OwnedEvent extends Event implements CalendarEventOwnerInterface
{
    private ?UserInterface $owner = null;

    public function getOwner(): ?UserInterface
    {
        return $this->owner;
    }

    public function setOwner(?UserInterface $owner): static
    {
        $this->owner = $owner;

        return $this;
    }
}
