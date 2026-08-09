<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Api;

use Doctrine\ORM\EntityManagerInterface;
use JeanSebastienChristophe\CalendarBundle\Api\ApiCsrfValidator;
use JeanSebastienChristophe\CalendarBundle\Api\CalendarEventApiController;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;
use JeanSebastienChristophe\CalendarBundle\Form\EventType;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use JeanSebastienChristophe\CalendarBundle\Security\EventAccessChecker;
use JeanSebastienChristophe\CalendarBundle\Serializer\CalendarEventNormalizer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\CoreExtension;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\FormFactory;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormRegistry;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\ResolvedFormTypeFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The write endpoints are exercised through a real form factory, and therefore
 * through the same EventType the Twig UI uses.
 *
 * The factory is assembled by hand rather than inherited from TypeTestCase
 * because the controller also needs the form registry, which that base class
 * does not expose.
 */
class CalendarEventApiControllerTest extends TestCase
{
    private EntityManagerInterface|MockObject $entityManager;
    private FormRegistryInterface $registry;
    private FormFactoryInterface $factory;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);

        $this->registry = new FormRegistry(
            [
                new CoreExtension(),
                new PreloadedExtension([new EventType(Event::class)], []),
            ],
            new ResolvedFormTypeFactory()
        );
        $this->factory = new FormFactory($this->registry);
    }

    private function controller(
        ?EventAccessChecker $accessChecker = null,
        ?ApiCsrfValidator $csrf = null,
    ): CalendarEventApiController {
        return new CalendarEventApiController(
            $this->entityManager,
            $this->factory,
            $this->registry,
            new CalendarEventNormalizer(),
            $accessChecker ?? new EventAccessChecker(),
            $csrf ?? new ApiCsrfValidator(enabled: false),
            Event::class
        );
    }

    /**
     * @param array<string, mixed>|string|null $body
     */
    private function request(array|string|null $body = null, string $method = 'POST', array $headers = []): Request
    {
        $content = match (true) {
            $body === null => '',
            \is_string($body) => $body,
            default => json_encode($body, \JSON_THROW_ON_ERROR),
        };

        $request = Request::create('/events/api/events', $method, content: $content);

        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return $request;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function persistedEvent(string $title = 'Réunion'): Event
    {
        return (new Event())
            ->setTitle($title)
            ->setStartDate(new \DateTime('2025-01-15 10:00:00'))
            ->setEndDate(new \DateTime('2025-01-15 11:00:00'));
    }

    // --- Create -------------------------------------------------------------

    public function testCreateReturns201AndTheNormalizedEvent(): void
    {
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $response = $this->controller()->create($this->request([
            'title' => 'Réunion',
            'startDate' => '2025-01-15T10:00:00',
            'endDate' => '2025-01-15T11:00:00',
            'color' => '#ff0000',
        ]));

        $this->assertSame(201, $response->getStatusCode());

        $payload = $this->json($response);
        $this->assertSame('Réunion', $payload['title']);
        $this->assertSame('#ff0000', $payload['color']);
    }

    /**
     * What the API emits must be what it accepts. The normalizer outputs RFC
     * 3339 with an offset; if the form rejected it, a client could not send
     * back an event it had just read.
     */
    public function testTheEmittedDateFormatIsAccepted(): void
    {
        $emitted = (new CalendarEventNormalizer())->normalize($this->persistedEvent());

        $response = $this->controller()->create($this->request([
            'title' => 'Réunion',
            'startDate' => $emitted['start'],
            'endDate' => $emitted['end'],
        ]));

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame($emitted['start'], $this->json($response)['start']);
    }

    public function testCreateRejectsAnInvalidPayloadWith422AndFieldErrors(): void
    {
        $this->entityManager->expects($this->never())->method('flush');

        // startDate is required by the form, and cannot be a plain word.
        $response = $this->controller()->create($this->request([
            'title' => 'Réunion',
            'startDate' => 'not-a-date',
            'endDate' => '2025-01-15T11:00:00',
        ]));

        $this->assertSame(422, $response->getStatusCode());

        $payload = $this->json($response);
        $this->assertSame('Validation failed.', $payload['error']);
        $this->assertNotEmpty($payload['violations']);
        $this->assertSame('startDate', $payload['violations'][0]['field']);
    }

    public function testAMalformedBodyIsRejectedWith400(): void
    {
        $response = $this->controller()->create($this->request('{not json'));

        $this->assertSame(400, $response->getStatusCode());
        $this->assertArrayHasKey('error', $this->json($response));
    }

    public function testANonObjectBodyIsRejectedWith400(): void
    {
        $response = $this->controller()->create($this->request('"a string"'));

        $this->assertSame(400, $response->getStatusCode());
    }

    // --- Update -------------------------------------------------------------

    public function testPatchLeavesOmittedFieldsUntouched(): void
    {
        $event = $this->persistedEvent();
        $this->entityManager->expects($this->once())->method('flush');

        $response = $this->controller()->update(
            $this->request(['title' => 'Renommée'], 'PATCH'),
            $event
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Renommée', $event->getTitle());
        // Not submitted, so preserved.
        $this->assertSame('2025-01-15 10:00:00', $event->getStartDate()->format('Y-m-d H:i:s'));
    }

    public function testPutClearsTheFieldsItOmits(): void
    {
        $event = $this->persistedEvent();
        $event->setDescription('Ancienne description');

        $response = $this->controller()->update(
            $this->request([
                'title' => 'Remplacée',
                'startDate' => '2025-02-01T08:00:00',
                'endDate' => '2025-02-01T09:00:00',
            ], 'PUT'),
            $event
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($event->getDescription(), 'PUT replaces the event, so an omitted field is cleared');
    }

    // --- Delete -------------------------------------------------------------

    public function testDeleteReturns204WithoutBody(): void
    {
        $event = $this->persistedEvent();

        $this->entityManager->expects($this->once())->method('remove')->with($event);
        $this->entityManager->expects($this->once())->method('flush');

        $response = $this->controller()->delete($this->request(method: 'DELETE'), $event);

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('', $response->getContent());
    }

    // --- Exclusions ---------------------------------------------------------

    public function testExcludeRemovesAnOccurrence(): void
    {
        $event = $this->persistedEvent();
        $this->entityManager->expects($this->once())->method('flush');

        $response = $this->controller()->exclude(
            $this->request(['date' => '2025-01-15']),
            $event
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($event->isExcludedDate(new \DateTime('2025-01-15')));
    }

    public function testIncludeRestoresAnOccurrence(): void
    {
        $event = $this->persistedEvent();
        $event->excludeDate(new \DateTime('2025-01-15'));

        $response = $this->controller()->include(
            $this->request(method: 'DELETE'),
            $event,
            '2025-01-15'
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertFalse($event->isExcludedDate(new \DateTime('2025-01-15')));
    }

    public function testExcludeRejectsAnInvalidDate(): void
    {
        $response = $this->controller()->exclude(
            $this->request(['date' => '2025-02-31']),
            $this->persistedEvent()
        );

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testExcludeRejectsAMissingDate(): void
    {
        $response = $this->controller()->exclude($this->request([]), $this->persistedEvent());

        $this->assertSame(400, $response->getStatusCode());
    }

    // --- CSRF ---------------------------------------------------------------

    private function csrf(bool $valid): ApiCsrfValidator
    {
        $manager = $this->createMock(CsrfTokenManagerInterface::class);
        $manager->method('isTokenValid')->willReturn($valid);

        return new ApiCsrfValidator($manager, enabled: true);
    }

    public function testAWriteWithoutTheCsrfHeaderIsRejectedWith403(): void
    {
        $this->entityManager->expects($this->never())->method('flush');

        $response = $this->controller(csrf: $this->csrf(valid: false))->create($this->request([
            'title' => 'Réunion',
            'startDate' => '2025-01-15T10:00:00',
            'endDate' => '2025-01-15T11:00:00',
        ]));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString(ApiCsrfValidator::HEADER, $this->json($response)['error']);
    }

    public function testAValidCsrfHeaderLetsTheWriteThrough(): void
    {
        $response = $this->controller(csrf: $this->csrf(valid: true))->create($this->request(
            [
                'title' => 'Réunion',
                'startDate' => '2025-01-15T10:00:00',
                'endDate' => '2025-01-15T11:00:00',
            ],
            headers: [ApiCsrfValidator::HEADER => 'a-token']
        ));

        $this->assertSame(201, $response->getStatusCode());
    }

    public function testDeleteIsCsrfGuardedToo(): void
    {
        $this->entityManager->expects($this->never())->method('remove');

        $response = $this->controller(csrf: $this->csrf(valid: false))
            ->delete($this->request(method: 'DELETE'), $this->persistedEvent());

        $this->assertSame(403, $response->getStatusCode());
    }

    /**
     * Enabling CSRF without a token manager would silently protect nothing.
     */
    public function testEnablingCsrfWithoutATokenManagerFails(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageMatches('/calendar\.api\.csrf/');

        new ApiCsrfValidator(null, enabled: true);
    }

    public function testTheCurrentTokenIsOnlyExposedWhenEnabled(): void
    {
        $this->assertNull((new ApiCsrfValidator(enabled: false))->currentToken());
    }

    /**
     * Regression: the controller must disable the form's own CSRF check, since
     * a JSON client sends no hidden token. It may only pass the
     * `csrf_protection` option when the form CSRF extension is registered —
     * passing an unknown option to the resolver throws — so both wirings are
     * covered here.
     */
    public function testCreateWorksWhenTheFormCsrfExtensionIsRegistered(): void
    {
        $tokenManager = $this->createMock(CsrfTokenManagerInterface::class);

        $registry = new FormRegistry(
            [
                new CoreExtension(),
                new CsrfExtension($tokenManager),
                new PreloadedExtension([new EventType(Event::class)], []),
            ],
            new ResolvedFormTypeFactory()
        );

        $this->assertTrue(
            $registry->getType(EventType::class)->getOptionsResolver()->isDefined('csrf_protection'),
            'this test is only meaningful if the option exists here'
        );

        $controller = new CalendarEventApiController(
            $this->entityManager,
            new FormFactory($registry),
            $registry,
            new CalendarEventNormalizer(),
            new EventAccessChecker(),
            new ApiCsrfValidator(enabled: false),
            Event::class
        );

        // No form token is submitted; the write must still go through.
        $response = $controller->create($this->request([
            'title' => 'Réunion',
            'startDate' => '2025-01-15T10:00:00',
            'endDate' => '2025-01-15T11:00:00',
        ]));

        $this->assertSame(201, $response->getStatusCode());
    }

    // --- Authorization ------------------------------------------------------

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function guardedWrites(): iterable
    {
        yield 'create' => ['create', CalendarPermissions::CREATE];
        yield 'update' => ['update', CalendarPermissions::EDIT];
        yield 'delete' => ['delete', CalendarPermissions::DELETE];
        yield 'exclude' => ['exclude', CalendarPermissions::EDIT];
        yield 'include' => ['include', CalendarPermissions::EDIT];
    }

    /**
     * @dataProvider guardedWrites
     */
    public function testWritesAreDeniedWhenTheVoterRefuses(string $action, string $attribute): void
    {
        $this->entityManager->expects($this->never())->method('flush');

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(false);

        $controller = $this->controller(new EventAccessChecker($authorizationChecker, enabled: true));

        $event = $this->persistedEvent();
        $arguments = match ($action) {
            'create' => [$this->request([])],
            'update' => [$this->request([], 'PATCH'), $event],
            'delete' => [$this->request(method: 'DELETE'), $event],
            'exclude' => [$this->request(['date' => '2025-01-15']), $event],
            'include' => [$this->request(method: 'DELETE'), $event, '2025-01-15'],
        };

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessageMatches('/' . $attribute . '/');

        $controller->{$action}(...$arguments);
    }
}
