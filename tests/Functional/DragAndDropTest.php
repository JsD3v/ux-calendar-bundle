<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\SecurityBundle\SecurityBundle;

class DragAndDropTest extends FunctionalTestCase
{
    /**
     * @param array<string, string> $server
     */
    private function token(KernelBrowser $client, array $server = []): string
    {
        $crawler = $client->request('GET', '/events/2025/01', server: $server);

        return (string) $crawler->filter('[data-controller="calendar"]')->attr('data-calendar-move-token-value');
    }

    private function reload(int $id): Event
    {
        $this->entityManager()->clear();
        $event = $this->entityManager()->find(Event::class, $id);
        $this->assertInstanceOf(Event::class, $event);

        return $event;
    }

    public function testAnEventMovesWithItsDurationAndExcludedDates(): void
    {
        $client = $this->browser(['calendar' => ['drag_and_drop' => true]]);
        $event = $this->persistEvent(start: '2025-01-15 10:30:00', end: '2025-01-17 11:00:00');
        $event->excludeDate(new \DateTime('2025-01-16'));
        $this->entityManager()->flush();
        $id = (int) $event->getId();

        $client->request('POST', "/events/$id/move", ['_token' => $this->token($client), 'days' => '20', 'hours' => '-2']);
        $this->assertResponseStatusCodeSame(204);

        $event = $this->reload($id);
        $this->assertSame('2025-02-04 08:30', $event->getStartDate()?->format('Y-m-d H:i'));
        $this->assertSame('2025-02-06 09:00', $event->getEndDate()?->format('Y-m-d H:i'));
        $this->assertSame(['2025-02-05'], $event->getExcludedDates());
    }

    public function testInvalidRequestsChangeNothing(): void
    {
        $client = $this->browser(['calendar' => ['drag_and_drop' => true]]);
        $id = (int) $this->persistEvent()->getId();
        $token = $this->token($client);

        foreach ([
            [['_token' => 'forged', 'days' => '1'], 403],
            [['days' => '1'], 403],
            [['_token' => $token, 'days' => 'tomorrow'], 422],
            [['_token' => $token, 'days' => '999999'], 422],
            [['_token' => $token, 'hours' => '48'], 422],
        ] as [$body, $status]) {
            $client->request('POST', "/events/$id/move", $body);
            $this->assertResponseStatusCodeSame($status);
        }

        $this->assertSame('2025-01-15 10:00', $this->reload($id)->getStartDate()?->format('Y-m-d H:i'));
    }

    public function testItIsOffByDefault(): void
    {
        $client = $this->browser();
        $id = $this->persistEvent()->getId();

        $this->assertCount(0, $client->request('GET', '/events/2025/01')->filter('[draggable="true"]'));
        $client->request('POST', "/events/$id/move", ['days' => '1']);
        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * What is offered and what is accepted must follow the same permission.
     */
    public function testItFollowsTheEditPermission(): void
    {
        $client = $this->browser([
            'bundles' => [SecurityBundle::class],
            'calendar' => [
                'drag_and_drop' => true,
                'security' => ['enabled' => true, 'roles' => ['edit' => 'ROLE_CALENDAR_MANAGER']],
            ],
        ]);
        $id = $this->persistEvent()->getId();

        foreach (['user' => [0, 403], 'manager' => [1, 204]] as $name => [$draggable, $status]) {
            $auth = ['PHP_AUTH_USER' => $name, 'PHP_AUTH_PW' => 'pw'];
            $token = $this->token($client, $auth);
            $this->assertCount($draggable, $client->getCrawler()->filter('[draggable="true"]'), $name);

            $client->request('POST', "/events/$id/move", ['_token' => $token, 'days' => '1'], server: $auth);
            $this->assertResponseStatusCodeSame($status, $name);
        }
    }
}
