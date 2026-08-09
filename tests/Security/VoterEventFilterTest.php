<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Security;

use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use JeanSebastienChristophe\CalendarBundle\Security\PermissiveEventFilter;
use JeanSebastienChristophe\CalendarBundle\Security\VoterEventFilter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class VoterEventFilterTest extends TestCase
{
    public function testOnlyViewableEventsAreKept(): void
    {
        $mine = (new Event())->setTitle('Mien');
        $theirs = (new Event())->setTitle('Autre');

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')
            ->willReturnCallback(
                fn (string $attribute, $subject) => $attribute === CalendarPermissions::VIEW && $subject === $mine
            );

        $this->assertSame([$mine], (new VoterEventFilter($authorizationChecker))->filter([$mine, $theirs]));
    }

    public function testTheResultIsReindexed(): void
    {
        $kept = (new Event())->setTitle('Gardé');
        $dropped = (new Event())->setTitle('Écarté');

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(fn ($a, $subject) => $subject === $kept);

        // Dropping the first element must not leave a hole: consumers and the
        // JSON payload expect a list.
        $this->assertSame([0], array_keys((new VoterEventFilter($authorizationChecker))->filter([$dropped, $kept])));
    }

    public function testThePermissiveFilterKeepsEverythingAsAList(): void
    {
        $events = [3 => new Event(), 7 => new Event()];

        $filtered = (new PermissiveEventFilter())->filter($events);

        $this->assertCount(2, $filtered);
        $this->assertSame([0, 1], array_keys($filtered));
    }
}
