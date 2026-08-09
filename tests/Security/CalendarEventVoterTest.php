<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Security;

use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarEventVoter;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use JeanSebastienChristophe\CalendarBundle\Tests\Fixtures\OwnedEvent;
use JeanSebastienChristophe\CalendarBundle\Tests\Fixtures\TestUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class CalendarEventVoterTest extends TestCase
{
    /**
     * @param array<string, string|null> $roles
     */
    private function voter(
        array $roles = [],
        ?string $adminRole = 'ROLE_ADMIN',
        bool $ownerOnly = true,
        bool $private = false,
    ): CalendarEventVoter {
        return new CalendarEventVoter($roles, $adminRole, $ownerOnly, $private);
    }

    private function token(?UserInterface $user): TokenInterface
    {
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $token->method('getRoleNames')->willReturn($user?->getRoles() ?? []);

        return $token;
    }

    private function vote(
        CalendarEventVoter $voter,
        ?UserInterface $user,
        string $attribute,
        mixed $subject = null
    ): int {
        return $voter->vote($this->token($user), $subject, [$attribute]);
    }

    public function testUnrelatedAttributesAreAbstained(): void
    {
        $result = $this->vote($this->voter(), new TestUser('alice'), 'ROLE_SOMETHING_ELSE');

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    public function testAnUnauthenticatedUserIsDenied(): void
    {
        foreach (CalendarPermissions::ALL as $attribute) {
            $this->assertSame(
                VoterInterface::ACCESS_DENIED,
                $this->vote($this->voter(), null, $attribute, new Event()),
                $attribute
            );
        }
    }

    public function testAnAuthenticatedUserIsGrantedByDefault(): void
    {
        $user = new TestUser('alice');

        foreach (CalendarPermissions::ALL as $attribute) {
            $this->assertSame(
                VoterInterface::ACCESS_GRANTED,
                $this->vote($this->voter(), $user, $attribute, new Event()),
                $attribute
            );
        }
    }

    // --- Role requirements --------------------------------------------------

    public function testAConfiguredRoleIsRequired(): void
    {
        $voter = $this->voter([CalendarPermissions::DELETE => 'ROLE_CALENDAR_MANAGER']);

        $plain = new TestUser('alice');
        $manager = new TestUser('bob', ['ROLE_USER', 'ROLE_CALENDAR_MANAGER']);

        $this->assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote($voter, $plain, CalendarPermissions::DELETE, new Event())
        );
        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($voter, $manager, CalendarPermissions::DELETE, new Event())
        );

        // Other attributes remain unaffected.
        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($voter, $plain, CalendarPermissions::EDIT, new Event())
        );
    }

    public function testTheAdminRoleBypassesRoleRequirements(): void
    {
        $voter = $this->voter([CalendarPermissions::DELETE => 'ROLE_CALENDAR_MANAGER']);
        $admin = new TestUser('root', ['ROLE_USER', 'ROLE_ADMIN']);

        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($voter, $admin, CalendarPermissions::DELETE, new Event())
        );
    }

    public function testTheAdminBypassCanBeDisabled(): void
    {
        $voter = $this->voter([CalendarPermissions::DELETE => 'ROLE_CALENDAR_MANAGER'], adminRole: null);
        $admin = new TestUser('root', ['ROLE_USER', 'ROLE_ADMIN']);

        $this->assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote($voter, $admin, CalendarPermissions::DELETE, new Event())
        );
    }

    // --- Ownership ----------------------------------------------------------

    public function testOwnershipRestrictsEditingAndDeleting(): void
    {
        $alice = new TestUser('alice');
        $bob = new TestUser('bob');

        $event = (new OwnedEvent())->setOwner($alice);

        foreach ([CalendarPermissions::EDIT, CalendarPermissions::DELETE] as $attribute) {
            $this->assertSame(
                VoterInterface::ACCESS_GRANTED,
                $this->vote($this->voter(), $alice, $attribute, $event),
                $attribute . ' for the owner'
            );
            $this->assertSame(
                VoterInterface::ACCESS_DENIED,
                $this->vote($this->voter(), $bob, $attribute, $event),
                $attribute . ' for a stranger'
            );
        }
    }

    /**
     * Doctrine commonly hands back a different instance for the same user, so
     * the check must compare identifiers rather than object identity.
     */
    public function testOwnershipComparesIdentifiersNotInstances(): void
    {
        $event = (new OwnedEvent())->setOwner(new TestUser('alice'));

        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($this->voter(), new TestUser('alice'), CalendarPermissions::EDIT, $event)
        );
    }

    public function testOwnershipDoesNotGateReading(): void
    {
        $event = (new OwnedEvent())->setOwner(new TestUser('alice'));

        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($this->voter(), new TestUser('bob'), CalendarPermissions::VIEW, $event),
            'a shared calendar must stay readable by non-owners'
        );
    }

    public function testAnOwnerlessEventIsNotEditableUnderOwnerOnly(): void
    {
        $event = new OwnedEvent(); // no owner

        $this->assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote($this->voter(), new TestUser('alice'), CalendarPermissions::EDIT, $event)
        );
    }

    public function testOwnershipCanBeDisabled(): void
    {
        $event = (new OwnedEvent())->setOwner(new TestUser('alice'));

        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($this->voter(ownerOnly: false), new TestUser('bob'), CalendarPermissions::EDIT, $event)
        );
    }

    public function testEventsNotImplementingTheOwnerContractAreShared(): void
    {
        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($this->voter(), new TestUser('bob'), CalendarPermissions::EDIT, new Event()),
            'an entity that does not opt into ownership must stay editable'
        );
    }

    // --- Private calendars --------------------------------------------------

    /**
     * By default a calendar is shared: ownership gates writing only. Under
     * `private`, VIEW becomes owner-gated too, which is what turns it into a
     * per-user calendar.
     */
    public function testPrivateModeGatesViewOnOwnership(): void
    {
        $event = (new OwnedEvent())->setOwner(new TestUser('alice'));
        $bob = new TestUser('bob');

        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($this->voter(), $bob, CalendarPermissions::VIEW, $event),
            'shared by default'
        );

        $this->assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote($this->voter(private: true), $bob, CalendarPermissions::VIEW, $event)
        );
    }

    public function testPrivateModeStillGrantsTheOwner(): void
    {
        $alice = new TestUser('alice');
        $event = (new OwnedEvent())->setOwner($alice);

        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($this->voter(private: true), $alice, CalendarPermissions::VIEW, $event)
        );
    }

    public function testPrivateModeLeavesTheCalendarPagesReachable(): void
    {
        // VIEW without a subject is the calendar page itself, not an event.
        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($this->voter(private: true), new TestUser('bob'), CalendarPermissions::VIEW)
        );
    }

    public function testPrivateModeDoesNotAffectEntitiesWithoutAnOwner(): void
    {
        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($this->voter(private: true), new TestUser('bob'), CalendarPermissions::VIEW, new Event()),
            'an entity not opting into ownership stays shared'
        );
    }

    public function testCreateIsNotSubjectToOwnership(): void
    {
        $this->assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($this->voter(), new TestUser('alice'), CalendarPermissions::CREATE)
        );
    }
}
