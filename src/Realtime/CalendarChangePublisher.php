<?php

namespace JeanSebastienChristophe\CalendarBundle\Realtime;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Tells the open calendars that something changed, whatever changed it: the
 * calendar itself, the JSON API, EasyAdmin or the application's own code.
 *
 * The message carries no event data. Every browser reloads its own view, so
 * authorization and per-user filtering apply exactly as on a normal request;
 * broadcasting the events themselves would bypass both.
 */
class CalendarChangePublisher
{
    public const STREAM = '<turbo-stream action="calendar-refresh"></turbo-stream>';

    private bool $changed = false;

    /**
     * @param class-string $eventClass
     */
    public function __construct(
        private readonly HubInterface $hub,
        private readonly string $eventClass,
        private readonly string $topic,
        private readonly bool $private,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $unitOfWork = $args->getObjectManager()->getUnitOfWork();
        $this->changed = false;

        foreach ([
            $unitOfWork->getScheduledEntityInsertions(),
            $unitOfWork->getScheduledEntityUpdates(),
            $unitOfWork->getScheduledEntityDeletions(),
        ] as $entities) {
            foreach ($entities as $entity) {
                if ($entity instanceof $this->eventClass) {
                    $this->changed = true;

                    return;
                }
            }
        }
    }

    public function postFlush(): void
    {
        if (!$this->changed) {
            return;
        }

        $this->changed = false;

        try {
            $this->hub->publish(new Update($this->topic, self::STREAM, $this->private));
        } catch (\Throwable $e) {
            // The event is saved; an unreachable hub must not say otherwise.
            $this->logger?->error('The calendar change could not be published to Mercure.', ['exception' => $e]);
        }
    }
}
