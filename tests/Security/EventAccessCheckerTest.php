<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Security;

use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use JeanSebastienChristophe\CalendarBundle\Security\EventAccessChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class EventAccessCheckerTest extends TestCase
{
    public function testEverythingIsGrantedWhenSecurityIsDisabled(): void
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects($this->never())->method('isGranted');

        $checker = new EventAccessChecker($authorizationChecker, enabled: false);

        $this->assertTrue($checker->isGranted(CalendarPermissions::DELETE, new Event()));
        $checker->denyUnlessGranted(CalendarPermissions::DELETE, new Event());
    }

    /**
     * An application without SecurityBundle gets no authorization checker; the
     * bundle must keep working rather than fatal.
     */
    public function testEverythingIsGrantedWithoutAnAuthorizationChecker(): void
    {
        $checker = new EventAccessChecker(null, enabled: true);

        $this->assertTrue($checker->isGranted(CalendarPermissions::EDIT, new Event()));
    }

    public function testTheDecisionIsDelegatedWhenEnabled(): void
    {
        $event = new Event();

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects($this->once())
            ->method('isGranted')
            ->with(CalendarPermissions::EDIT, $event)
            ->willReturn(false);

        $checker = new EventAccessChecker($authorizationChecker, enabled: true);

        $this->assertFalse($checker->isGranted(CalendarPermissions::EDIT, $event));
    }

    public function testDenyUnlessGrantedThrowsOnDenial(): void
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(false);

        $checker = new EventAccessChecker($authorizationChecker, enabled: true);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessageMatches('/CALENDAR_EVENT_DELETE/');

        $checker->denyUnlessGranted(CalendarPermissions::DELETE, new Event());
    }

    public function testDenyUnlessGrantedPassesOnGrant(): void
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(true);

        $checker = new EventAccessChecker($authorizationChecker, enabled: true);

        $checker->denyUnlessGranted(CalendarPermissions::DELETE, new Event());
        $this->addToAssertionCount(1);
    }
}
