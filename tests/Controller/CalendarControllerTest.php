<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Controller;

use JeanSebastienChristophe\CalendarBundle\Controller\CalendarController;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use JeanSebastienChristophe\CalendarBundle\Security\EventAccessChecker;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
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

    /**
     * Every action must consult the access checker before doing anything else,
     * so a denial cannot be bypassed by, say, a valid CSRF token.
     *
     * @return iterable<string, array{string, string, bool}>
     */
    public static function guardedActions(): iterable
    {
        yield 'month' => ['month', CalendarPermissions::VIEW, false];
        yield 'week' => ['week', CalendarPermissions::VIEW, false];
        yield 'day' => ['day', CalendarPermissions::VIEW, false];
        yield 'new' => ['new', CalendarPermissions::CREATE, false];
        yield 'edit' => ['edit', CalendarPermissions::EDIT, true];
        yield 'excludeDate' => ['excludeDate', CalendarPermissions::EDIT, true];
        yield 'delete' => ['delete', CalendarPermissions::DELETE, true];
    }

    /**
     * @dataProvider guardedActions
     */
    public function testActionsAreDeniedWhenTheVoterRefuses(string $action, string $attribute, bool $needsEvent): void
    {
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(false);

        $controller = new CalendarController(
            $this->entityManager,
            Event::class,
            ['enabled' => ['month', 'week', 'day'], 'default' => 'month'],
            null,
            new EventAccessChecker($authorizationChecker, enabled: true)
        );

        $event = new Event();
        $arguments = match ($action) {
            'month' => ['2025', '01'],
            'week', 'day' => ['2025-01-15'],
            'new' => [new Request()],
            'edit' => [new Request(), $event],
            'excludeDate' => [new Request(), $event, '2025-01-15'],
            'delete' => [new Request(), $event],
        };

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessageMatches('/' . $attribute . '/');

        $controller->{$action}(...$arguments);
    }

    public function testTheDefaultControllerNeverDeniesAccess(): void
    {
        // A calendar left unconfigured must behave exactly as before
        // authorization existed: no access checker, no denial.
        $denied = false;

        try {
            $this->controller->month('2025', '01');
        } catch (AccessDeniedException $e) {
            $denied = true;
        } catch (\Throwable $e) {
            // Rendering needs a container the unit test does not provide;
            // reaching that point already proves the gate let the call through.
        }

        $this->assertFalse($denied, 'An unconfigured calendar must not deny access.');
    }
}
