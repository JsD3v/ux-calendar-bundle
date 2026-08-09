<?php

namespace JeanSebastienChristophe\CalendarBundle\Security;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Single entry point used by the calendar controllers to authorize an action.
 *
 * It exists so the bundle can depend on authorization without depending on the
 * Security component: when `calendar.security.enabled` is false, or when no
 * security layer is installed at all, every check passes and the bundle behaves
 * exactly as it did before authorization was introduced.
 */
class EventAccessChecker
{
    public function __construct(
        private readonly ?AuthorizationCheckerInterface $authorizationChecker = null,
        private readonly bool $enabled = false,
    ) {
    }

    public function isGranted(string $attribute, ?CalendarEventInterface $event = null): bool
    {
        if (!$this->enabled || $this->authorizationChecker === null) {
            return true;
        }

        return $this->authorizationChecker->isGranted($attribute, $event);
    }

    /**
     * @throws AccessDeniedException
     */
    public function denyUnlessGranted(string $attribute, ?CalendarEventInterface $event = null): void
    {
        if ($this->isGranted($attribute, $event)) {
            return;
        }

        throw new AccessDeniedException(sprintf('Access denied for calendar attribute "%s".', $attribute));
    }
}
