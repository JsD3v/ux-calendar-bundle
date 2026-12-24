<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional\Fixtures;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Stands in for the connection to the Mercure hub.
 */
final class RecordingHubClient
{
    /** @var list<string> the bodies published */
    public static array $published = [];

    public static bool $down = false;

    public static function create(): MockHttpClient
    {
        self::$published = [];

        return new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            if (self::$down) {
                return new MockResponse('', ['error' => 'Connection refused']);
            }

            self::$published[] = \is_string($options['body']) ? $options['body'] : '';

            return new MockResponse('urn:uuid:1');
        });
    }
}
