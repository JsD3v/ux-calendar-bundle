<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\ICal;

use JeanSebastienChristophe\CalendarBundle\ICal\ExternalEvent;
use JeanSebastienChristophe\CalendarBundle\ICal\ICalendarEventProvider;
use JeanSebastienChristophe\CalendarBundle\ICal\ICalendarParser;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class ICalendarEventProviderTest extends TestCase
{
    private const BODY = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:a\r\nDTSTART:20250115T090000Z\r\nSUMMARY:Externe\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
    private const SECRET = 'private-0123456789';

    private AbstractLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new class extends AbstractLogger {
            public string $output = '';

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->output .= $message . json_encode($context) . "\n";
            }
        };
    }

    /**
     * @param array<string, string> $urls
     */
    private function provider(MockHttpClient $client, array $urls = ['google' => 'https://calendar.test/' . self::SECRET . '/basic.ics']): ICalendarEventProvider
    {
        return new ICalendarEventProvider(
            $client,
            new ArrayAdapter(),
            new ICalendarParser($this->logger),
            array_map(static fn (string $url) => ['url' => $url, 'color' => null], $urls),
            logger: $this->logger,
        );
    }

    /**
     * @return string[]
     */
    private function titles(ICalendarEventProvider $provider): array
    {
        return array_map(
            static fn (ExternalEvent $event) => $event->getTitle(),
            $provider->findBetween(new \DateTime('2025-01-01'), new \DateTime('2025-01-31'))
        );
    }

    public function testASourceIsDownloadedOnceThenCached(): void
    {
        $client = new MockHttpClient([new MockResponse(self::BODY)]);
        $provider = $this->provider($client);

        $this->assertSame(['Externe'], $this->titles($provider));
        $this->assertSame(['Externe'], $this->titles($provider));
        $this->assertSame(1, $client->getRequestsCount());
    }

    /**
     * A dead source must neither break the page, nor slow every page down, nor
     * leak its secret address into the logs.
     */
    public function testAFailingSourceIsSkippedRememberedAndLoggedWithoutItsUrl(): void
    {
        $client = new MockHttpClient(static fn (string $method, string $url) => str_contains($url, self::SECRET)
            ? new MockResponse('', ['error' => 'Could not resolve ' . $url])
            : new MockResponse(self::BODY));
        $provider = $this->provider($client, [
            'dead' => 'https://calendar.test/' . self::SECRET,
            'alive' => 'https://other.test/basic.ics',
        ]);

        $this->assertSame(['Externe'], $this->titles($provider));
        $this->assertSame(['Externe'], $this->titles($provider));
        $this->assertSame(2, $client->getRequestsCount());
        $this->assertStringContainsString('dead', $this->logger->output);
        $this->assertStringNotContainsString(self::SECRET, $this->logger->output);
    }

    public function testErrorPagesAndOversizedOrNonCalendarBodiesAreIgnored(): void
    {
        foreach ([
            new MockResponse('nope', ['http_code' => 404]),
            new MockResponse('<html>Sign in</html>'),
            new MockResponse((static function () {
                for ($i = 0; $i < 7; $i++) {
                    yield str_repeat('x', 1024 * 1024);
                }
            })()),
        ] as $response) {
            $this->assertSame([], $this->titles($this->provider(new MockHttpClient([$response]))));
        }
    }

    public function testWebcalIsHttpsAndPlainHttpIsRefused(): void
    {
        $requested = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requested) {
            $requested[] = $url;

            return new MockResponse(self::BODY);
        });

        $this->assertSame(['Externe'], $this->titles($this->provider($client, [
            'apple' => 'webcal://calendar.test/a.ics',
            'plain' => 'http://calendar.test/b.ics',
            'local' => 'file:///etc/passwd',
        ])));
        $this->assertSame(['https://calendar.test/a.ics'], $requested);
    }
}
