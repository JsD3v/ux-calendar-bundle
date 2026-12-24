<?php

namespace JeanSebastienChristophe\CalendarBundle\ICal;

use JeanSebastienChristophe\CalendarBundle\Service\CalendarViewBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The calendar as an iCalendar feed, for Google Calendar, Apple Calendar,
 * Outlook and anything else able to subscribe to a URL.
 *
 * Those services send neither a session nor credentials, so the token in the
 * URL is the only protection there is: whoever holds the URL reads the whole
 * calendar, `calendar.security` or not. Hence two opt-ins, importing
 * `config/routes/ical.yaml` and setting `calendar.ical.feed.token`.
 */
#[Route('%calendar.route_prefix%')]
class CalendarFeedController
{
    private const MIN_TOKEN_LENGTH = 32;

    public function __construct(
        private readonly CalendarViewBuilder $viewBuilder,
        private readonly ICalendarExporter $exporter,
        private readonly ?string $token = null,
        private readonly string $name = 'Calendar',
        private readonly int $pastDays = 90,
        private readonly int $futureDays = 365,
    ) {
    }

    #[Route('/feed/{token}.ics', name: 'calendar_ical_feed', requirements: ['token' => '[^/]+'], methods: ['GET'])]
    public function feed(Request $request, #[\SensitiveParameter] string $token): Response
    {
        if ($this->token === null) {
            throw new NotFoundHttpException('The calendar feed is disabled.');
        }

        // Checked here and not in the configuration: the value normally comes
        // from an environment variable, unknown when the container is built.
        if (\strlen($this->token) < self::MIN_TOKEN_LENGTH) {
            throw new \LogicException(sprintf(
                'calendar.ical.feed.token must be at least %d characters long. Generate one with: php -r "echo bin2hex(random_bytes(32));"',
                self::MIN_TOKEN_LENGTH
            ));
        }

        if (!hash_equals($this->token, $token)) {
            throw new NotFoundHttpException('Unknown calendar feed.');
        }

        $events = $this->viewBuilder->findStoredEventsBetween(
            new \DateTimeImmutable(sprintf('today -%d days', $this->pastDays)),
            new \DateTimeImmutable(sprintf('today +%d days', $this->futureDays)),
        );

        $response = new Response($this->exporter->export($events, $this->name, $request->getHost()), Response::HTTP_OK, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="calendar.ics"',
            'X-Robots-Tag' => 'noindex',
        ]);
        $response->setPrivate();
        $response->setEtag(hash('sha256', (string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
