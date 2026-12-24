<?php

namespace JeanSebastienChristophe\CalendarBundle\ICal;

use JeanSebastienChristophe\CalendarBundle\Contract\ExternalEventProviderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads the iCalendar URLs configured under `calendar.ical.sources`.
 *
 * Such a URL is usually a secret in itself (Google calls it the "secret
 * address"), so it must never reach a log or an error page. HttpClient puts
 * the URL in its exception messages: only the exception class is logged.
 */
class ICalendarEventProvider implements ExternalEventProviderInterface
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    /** How long a failing source is left alone before being tried again. */
    private const FAILURE_TTL = 60;

    /**
     * @param array<string, array{url: string, color: string|null}> $sources
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly ICalendarParser $parser,
        private readonly array $sources = [],
        private readonly int $cacheTtl = 900,
        private readonly float $timeout = 5.0,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function findBetween(\DateTimeInterface $start, \DateTimeInterface $end): array
    {
        $events = [];

        foreach ($this->sources as $name => $source) {
            $name = (string) $name;

            try {
                $contents = $this->contents($name, $source['url']);

                if ($contents !== null) {
                    $events = [...$events, ...$this->events($name, $source['color'], $contents, $start, $end)];
                }
            } catch (\Throwable $e) {
                $this->logFailure($name, $e);
            }
        }

        return $events;
    }

    private function contents(string $name, string $url): ?string
    {
        return $this->cache->get(
            'calendar_ical_body_' . hash('sha256', $url),
            function (ItemInterface $item) use ($name, $url): ?string {
                try {
                    $contents = $this->download($url);
                    $item->expiresAfter($this->cacheTtl);

                    return $contents;
                } catch (\Throwable $e) {
                    // Remember the failure, or every page view would wait for
                    // the timeout while the remote server is down.
                    $item->expiresAfter(self::FAILURE_TTL);
                    $this->logFailure($name, $e);

                    return null;
                }
            }
        );
    }

    /**
     * Parsing and expanding a large calendar is slow enough to be worth
     * caching. The key depends on the contents, so a refreshed calendar never
     * serves stale occurrences.
     *
     * @return ExternalEvent[]
     */
    private function events(string $name, ?string $color, string $contents, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        $key = hash('sha256', serialize([
            $name,
            $color,
            hash('sha256', $contents),
            $start->getTimestamp(),
            $end->getTimestamp(),
            date_default_timezone_get(),
        ]));

        return $this->cache->get(
            'calendar_ical_events_' . $key,
            function (ItemInterface $item) use ($name, $color, $contents, $start, $end): array {
                $item->expiresAfter($this->cacheTtl);

                try {
                    return $this->parser->parse($contents, $name, $color, $start, $end);
                } catch (\Throwable $e) {
                    $this->logFailure($name, $e);

                    return [];
                }
            }
        );
    }

    private function download(string $url): string
    {
        // Calendar applications hand out webcal:// links; it is HTTPS.
        $url = preg_replace('#^webcals?://#i', 'https://', trim($url)) ?? '';

        if (!str_starts_with(strtolower($url), 'https://')) {
            throw new \InvalidArgumentException('An external calendar URL must use https:// or webcal://.');
        }

        $response = $this->httpClient->request('GET', $url, [
            'headers' => ['Accept' => 'text/calendar'],
            'timeout' => $this->timeout,
            'max_duration' => $this->timeout * 2,
            'max_redirects' => 3,
            'buffer' => false,
        ]);

        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException('Unexpected HTTP status.');
        }

        $contents = '';

        foreach ($this->httpClient->stream($response) as $chunk) {
            $contents .= $chunk->getContent();

            if (\strlen($contents) > self::MAX_BYTES) {
                $response->cancel();

                throw new \LengthException('The external calendar is too large.');
            }
        }

        return $contents;
    }

    private function logFailure(string $name, \Throwable $e): void
    {
        $this->logger?->error('The external calendar "{source}" could not be read.', [
            'source' => $name,
            // Deliberately not the message: it may contain the secret URL.
            'error' => $e::class,
        ]);
    }
}
