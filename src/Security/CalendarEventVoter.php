<?php

namespace JeanSebastienChristophe\CalendarBundle\Security;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventOwnerInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Authorizes the calendar actions.
 *
 * The voter is only registered when `calendar.security.enabled` is true, so an
 * application that does not opt in keeps the historical behaviour where any
 * request holding a valid CSRF token may act on any event.
 *
 * Decision order for a given attribute:
 *  1. no authenticated user  -> deny;
 *  2. user holds `admin_role` -> allow, ownership is not checked;
 *  3. a role is configured for the attribute and the user lacks it -> deny;
 *  4. `owner_only` and the event implements {@see CalendarEventOwnerInterface}
 *     -> allow EDIT/DELETE (and VIEW under `private`) to its owner only;
 *  5. otherwise allow.
 *
 * @extends Voter<string, CalendarEventInterface|null>
 */
class CalendarEventVoter extends Voter
{
    /**
     * Ownership gates writing only; see CalendarEventOwnerInterface.
     */
    private const OWNED_ATTRIBUTES = [CalendarPermissions::EDIT, CalendarPermissions::DELETE];

    /** @var string[] */
    private readonly array $ownedAttributes;

    /**
     * @param array<string, string|null> $roles attribute => required role
     * @param bool $private make the calendar per-user by gating VIEW on
     *        ownership too, instead of leaving it shared
     */
    public function __construct(
        private readonly array $roles = [],
        private readonly ?string $adminRole = 'ROLE_ADMIN',
        private readonly bool $ownerOnly = true,
        bool $private = false,
    ) {
        $this->ownedAttributes = $private
            ? [...self::OWNED_ATTRIBUTES, CalendarPermissions::VIEW]
            : self::OWNED_ATTRIBUTES;
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!\in_array($attribute, CalendarPermissions::ALL, true)) {
            return false;
        }

        // VIEW and CREATE are also asked without a subject, for the calendar
        // pages themselves and for the creation form.
        return $subject === null || $subject instanceof CalendarEventInterface;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof UserInterface) {
            $vote?->addReason('The user is not authenticated.');

            return false;
        }

        $heldRoles = $token->getRoleNames();

        if ($this->adminRole !== null && \in_array($this->adminRole, $heldRoles, true)) {
            return true;
        }

        $requiredRole = $this->roles[$attribute] ?? null;

        if ($requiredRole !== null && !\in_array($requiredRole, $heldRoles, true)) {
            $vote?->addReason(sprintf('The user does not hold "%s", required for "%s".', $requiredRole, $attribute));

            return false;
        }

        if (
            $this->ownerOnly
            && \in_array($attribute, $this->ownedAttributes, true)
            && $subject instanceof CalendarEventOwnerInterface
        ) {
            return $this->isOwnedBy($subject, $user, $vote);
        }

        return true;
    }

    private function isOwnedBy(CalendarEventOwnerInterface $event, UserInterface $user, ?Vote $vote): bool
    {
        $owner = $event->getOwner();

        if ($owner === null) {
            $vote?->addReason('The event has no owner, so nobody owns it under "owner_only".');

            return false;
        }

        // Doctrine may hand back a different instance for the same user, so
        // compare identifiers rather than object identity.
        if ($owner->getUserIdentifier() !== $user->getUserIdentifier()) {
            $vote?->addReason('The user does not own this event.');

            return false;
        }

        return true;
    }
}
