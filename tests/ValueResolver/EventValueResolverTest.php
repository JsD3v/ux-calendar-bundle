<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\ValueResolver;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\ValueResolver\EventValueResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Turns the `{id}` of a calendar route into the configured event entity.
 *
 * Note that `resolve()` contains a `yield`, so PHP makes the whole method a
 * generator: nothing in it runs — not the type check, not the lookup, not the
 * 404 — until the returned iterable is actually traversed. Every test here
 * therefore iterates rather than merely calling.
 */
class EventValueResolverTest extends TestCase
{
    private function resolver(
        ?CalendarEventInterface $found,
        string $eventClass = Event::class,
        ?string &$queriedClass = null,
        mixed &$queriedId = null,
    ): EventValueResolver {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('find')->willReturnCallback(
            function ($id) use ($found, &$queriedId) {
                $queriedId = $id;

                return $found;
            }
        );

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturnCallback(
            function (string $class) use ($repository, &$queriedClass) {
                $queriedClass = $class;

                return $repository;
            }
        );

        return new EventValueResolver($entityManager, $eventClass);
    }

    private function argument(?string $type): ArgumentMetadata
    {
        return new ArgumentMetadata('event', $type, false, false, null);
    }

    private function request(?string $id): Request
    {
        $request = new Request();

        if ($id !== null) {
            $request->attributes->set('id', $id);
        }

        return $request;
    }

    /**
     * @return CalendarEventInterface[]
     */
    private function resolve(EventValueResolver $resolver, Request $request, ?string $type): array
    {
        return iterator_to_array($resolver->resolve($request, $this->argument($type)));
    }

    // --- Cases the resolver must decline ------------------------------------

    public function testItIgnoresAnArgumentOfAnotherType(): void
    {
        $resolved = $this->resolve($this->resolver(new Event()), $this->request('7'), \DateTime::class);

        $this->assertSame([], $resolved, 'only CalendarEventInterface arguments are ours to resolve');
    }

    public function testItIgnoresAnUntypedArgument(): void
    {
        $this->assertSame([], $this->resolve($this->resolver(new Event()), $this->request('7'), null));
    }

    /**
     * `{prefix}/new` has no id: the resolver must stand aside so the controller
     * can build a fresh event, not answer 404.
     */
    public function testItStandsAsideWhenTheRouteCarriesNoId(): void
    {
        $resolved = $this->resolve(
            $this->resolver(new Event()),
            $this->request(null),
            CalendarEventInterface::class
        );

        $this->assertSame([], $resolved);
    }

    // --- Resolution ---------------------------------------------------------

    public function testItYieldsTheEventFoundForTheRouteId(): void
    {
        $event = new Event();

        $resolved = $this->resolve(
            $this->resolver($event),
            $this->request('7'),
            CalendarEventInterface::class
        );

        $this->assertSame([$event], $resolved);
    }

    public function testItQueriesTheConfiguredEventClassWithTheRouteId(): void
    {
        $queriedClass = null;
        $queriedId = null;

        $resolver = $this->resolver(new Event(), 'App\Entity\MyEvent', $queriedClass, $queriedId);

        $this->resolve($resolver, $this->request('42'), CalendarEventInterface::class);

        $this->assertSame('App\Entity\MyEvent', $queriedClass, 'calendar.event_class must drive the lookup');
        $this->assertSame('42', $queriedId);
    }

    public function testAnUnknownIdIsA404(): void
    {
        $resolver = $this->resolver(null);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessage('Event with id "999" not found.');

        $this->resolve($resolver, $this->request('999'), CalendarEventInterface::class);
    }

    /**
     * The lookup must not start before the generator is traversed, otherwise a
     * controller argument that is never resolved would still hit the database.
     */
    public function testNothingRunsUntilTheGeneratorIsTraversed(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('getRepository');

        (new EventValueResolver($entityManager, Event::class))
            ->resolve($this->request('7'), $this->argument(CalendarEventInterface::class));
    }
}
