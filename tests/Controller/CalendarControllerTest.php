<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Controller;

use JeanSebastienChristophe\CalendarBundle\Controller\CalendarController;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

class CalendarControllerTest extends TestCase
{
    private CalendarController $controller;
    private EntityManagerInterface|MockObject $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->controller = new CalendarController($this->entityManager, Event::class);
    }

    public function testControllerCanBeInstantiated(): void
    {
        $this->assertInstanceOf(CalendarController::class, $this->controller);
    }

    /**
     * Regression: a zero-padded month such as "05" is produced by the
     * calendar_month route (requirement \d{2}). Symfony's argument resolver
     * validates `int`-typed arguments with FILTER_VALIDATE_INT, which rejects
     * leading zeros and yields a 404 for months 01-09. The month() action must
     * therefore accept the route parameters as strings and cast them itself.
     *
     * @see https://www.php.net/filter_validate_int
     */
    public function testMonthActionAcceptsStringRouteParameters(): void
    {
        // Guard the resolver behaviour that caused the original 404.
        $this->assertFalse(
            filter_var('05', \FILTER_VALIDATE_INT),
            'FILTER_VALIDATE_INT must reject zero-padded values; this is why month must be a string.'
        );

        $parameters = (new \ReflectionMethod($this->controller, 'month'))->getParameters();

        $types = [];
        foreach ($parameters as $parameter) {
            $type = $parameter->getType();
            $types[$parameter->getName()] = $type instanceof \ReflectionNamedType ? $type->getName() : null;
        }

        $this->assertSame('string', $types['year'] ?? null, 'month() $year must be typed string');
        $this->assertSame('string', $types['month'] ?? null, 'month() $month must be typed string');
    }

    /**
     * The week/day routes use a date param (\d{4}-\d{2}-\d{2}); like month()
     * the controller must take it as a string to avoid scalar coercion issues.
     */
    public function testWeekAndDayActionsAcceptStringDateParameters(): void
    {
        foreach (['week', 'day'] as $action) {
            $parameter = (new \ReflectionMethod($this->controller, $action))->getParameters()[0];
            $type = $parameter->getType();

            $this->assertInstanceOf(\ReflectionNamedType::class, $type);
            $this->assertSame('string', $type->getName(), $action . '() $date must be typed string');
            $this->assertSame('date', $parameter->getName());
        }
    }
}
