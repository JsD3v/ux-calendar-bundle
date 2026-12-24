<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use JeanSebastienChristophe\CalendarBundle\Tests\Functional\Fixtures\RecordingHubClient;
use Symfony\Bundle\MercureBundle\MercureBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\UX\Turbo\StreamSourceRendererInterface;

class RealtimeTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        if (!interface_exists(StreamSourceRendererInterface::class)) {
            $this->markTestSkipped('calendar.realtime requires symfony/ux-turbo 3.1.');
        }

        RecordingHubClient::$down = false;
    }

    /**
     * The signal must never carry the event: it would reach people the
     * calendar hides it from.
     */
    public function testEveryChangeIsAnnouncedWithoutItsContent(): void
    {
        $this->browser(['bundles' => [MercureBundle::class], 'calendar' => ['realtime' => true]]);

        $event = $this->persistEvent('CONFIDENTIEL');
        $event->setTitle('CONFIDENTIEL bis');
        $this->entityManager()->flush();
        $this->entityManager()->flush(); // nothing changed, nothing to say
        $this->entityManager()->remove($event);
        $this->entityManager()->flush();

        $this->assertCount(3, RecordingHubClient::$published);
        foreach (RecordingHubClient::$published as $body) {
            $this->assertStringContainsString('calendar-refresh', $body);
            $this->assertStringContainsString('ux-calendar', $body);
            $this->assertStringNotContainsString('CONFIDENTIEL', $body);
            $this->assertStringNotContainsString('private=on', $body);
        }
    }

    public function testAnUnreachableHubDoesNotPreventSaving(): void
    {
        $this->browser(['bundles' => [MercureBundle::class], 'calendar' => ['realtime' => true]]);
        RecordingHubClient::$down = true;

        $this->assertNotNull($this->persistEvent()->getId());
    }

    public function testThePageSubscribes(): void
    {
        $client = $this->browser(['bundles' => [MercureBundle::class], 'calendar' => ['realtime' => true]]);
        $source = $client->request('GET', '/events/2025/01')->filter('turbo-mercure-stream-source');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $source);
        $this->assertStringContainsString('ux-calendar', (string) $source->attr('src'));
        $this->assertNull($source->attr('private'));
    }

    /**
     * With calendar.security, knowing when the calendar changes is reserved to
     * those who can see it.
     */
    public function testTheTopicIsPrivateWhenTheCalendarIsSecured(): void
    {
        $client = $this->browser([
            'bundles' => [SecurityBundle::class, MercureBundle::class],
            'calendar' => ['realtime' => true, 'security' => ['enabled' => true]],
        ]);
        $this->persistEvent();
        $this->assertStringContainsString('private=on', RecordingHubClient::$published[0]);

        $source = $client->request('GET', '/events/2025/01', server: ['PHP_AUTH_USER' => 'user', 'PHP_AUTH_PW' => 'pw'])
            ->filter('turbo-mercure-stream-source');
        $this->assertNotNull($source->attr('private'));
        $this->assertNotEmpty($client->getResponse()->headers->getCookies(), 'the page must grant the subscription');
    }

    public function testItIsOffByDefault(): void
    {
        $client = $this->browser();

        $this->assertCount(0, $client->request('GET', '/events/2025/01')->filter('turbo-mercure-stream-source'));
    }
}
