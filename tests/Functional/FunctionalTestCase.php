<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base for the tests that drive a real kernel over HTTP.
 *
 * Everything here is the real thing: the routes come from the file the bundle
 * ships, the schema is created from the bundle's own Doctrine mapping, and the
 * responses go through the router, Twig and the form component. What these
 * tests can catch and the unit tests cannot is wiring — a service that is not
 * registered, a template that does not exist, a route that never matches, a
 * bundle whose configuration is refused.
 */
abstract class FunctionalTestCase extends WebTestCase
{
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * @param array{calendar?: array<string, mixed>, bundles?: array<class-string>, api?: bool, feed?: bool, ical_body?: string} $options
     */
    protected static function createKernel(array $options = []): TestKernel
    {
        return new TestKernel(
            $options['calendar'] ?? [],
            $options['bundles'] ?? [],
            $options['api'] ?? false,
            $options['feed'] ?? false,
            $options['ical_body'] ?? null,
        );
    }

    /**
     * Boots the application and creates the schema in the in-memory database.
     *
     * @param array{calendar?: array<string, mixed>, bundles?: array<class-string>, api?: bool, feed?: bool, ical_body?: string} $options
     */
    protected function browser(array $options = []): KernelBrowser
    {
        $client = static::createClient($options);
        $client->disableReboot();

        $entityManager = $this->entityManager();
        (new SchemaTool($entityManager))
            ->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        return $client;
    }

    protected function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Persists an event through Doctrine, the way an application would.
     */
    protected function persistEvent(
        string $title = 'Réunion',
        string $start = '2025-01-15 10:00:00',
        string $end = '2025-01-15 11:00:00',
        bool $allDay = false,
    ): CalendarEventInterface {
        $event = (new Event())
            ->setTitle($title)
            ->setStartDate(new \DateTime($start))
            ->setEndDate(new \DateTime($end))
            ->setAllDay($allDay);

        $this->entityManager()->persist($event);
        $this->entityManager()->flush();

        return $event;
    }

    /**
     * @return array<string, mixed>
     */
    protected function json(KernelBrowser $client): array
    {
        return json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
