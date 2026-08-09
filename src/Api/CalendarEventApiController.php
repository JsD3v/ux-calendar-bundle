<?php

namespace JeanSebastienChristophe\CalendarBundle\Api;

use Doctrine\ORM\EntityManagerInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventNormalizerInterface;
use JeanSebastienChristophe\CalendarBundle\Form\EventType;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use JeanSebastienChristophe\CalendarBundle\Security\EventAccessChecker;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * JSON write endpoints, for front-ends driving the calendar themselves.
 *
 * Payloads go through {@see EventType} rather than a parallel deserialization:
 * an application that customized its form or its `event_class` gets the same
 * fields and the same validation constraints here as in the Twig UI. Two
 * diverging write paths would be a guarantee that one of them drifts.
 *
 * Like the read endpoint, these routes are only loaded if the application
 * imports `@CalendarBundle/config/routes/api.yaml`.
 */
#[Route('%calendar.route_prefix%/api')]
class CalendarEventApiController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FormFactoryInterface $formFactory,
        private readonly FormRegistryInterface $formRegistry,
        private readonly CalendarEventNormalizerInterface $normalizer,
        private readonly EventAccessChecker $accessChecker,
        private readonly ApiCsrfValidator $csrf,
        private readonly string $eventClass,
    ) {
    }

    /**
     * Whether EventType accepts the `csrf_protection` option; resolved on first
     * use. Not readonly: it memoizes the lookup done in createForm().
     */
    private ?bool $formCsrfOptionExists = null;

    #[Route('/events', name: 'calendar_api_event_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::CREATE);

        if (($denied = $this->guardCsrf($request)) !== null) {
            return $denied;
        }

        $payload = $this->decode($request);

        if ($payload instanceof Response) {
            return $payload;
        }

        $event = new ($this->eventClass)();

        if (!$event instanceof CalendarEventInterface) {
            throw new \RuntimeException('Event class must implement CalendarEventInterface');
        }

        $form = $this->createForm($event);
        $form->submit($payload);

        if (!$form->isValid()) {
            return $this->validationFailed($form);
        }

        $this->entityManager->persist($event);
        $this->entityManager->flush();

        return new JsonResponse($this->normalizer->normalize($event), Response::HTTP_CREATED);
    }

    #[Route('/events/{id}', name: 'calendar_api_event_update', requirements: ['id' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function update(Request $request, CalendarEventInterface $event): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::EDIT, $event);

        if (($denied = $this->guardCsrf($request)) !== null) {
            return $denied;
        }

        $payload = $this->decode($request);

        if ($payload instanceof Response) {
            return $payload;
        }

        $form = $this->createForm($event);

        // PATCH leaves the omitted fields untouched; PUT replaces the event.
        $form->submit($payload, $request->getMethod() === 'PUT');

        if (!$form->isValid()) {
            return $this->validationFailed($form);
        }

        $this->entityManager->flush();

        return new JsonResponse($this->normalizer->normalize($event));
    }

    #[Route('/events/{id}', name: 'calendar_api_event_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(Request $request, CalendarEventInterface $event): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::DELETE, $event);

        if (($denied = $this->guardCsrf($request)) !== null) {
            return $denied;
        }

        $this->entityManager->remove($event);
        $this->entityManager->flush();

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    /**
     * Removes a single occurrence, the JSON counterpart of the Turbo
     * `calendar_event_exclude_date` action.
     */
    #[Route('/events/{id}/exclusions', name: 'calendar_api_event_exclude', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function exclude(Request $request, CalendarEventInterface $event): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::EDIT, $event);

        if (($denied = $this->guardCsrf($request)) !== null) {
            return $denied;
        }

        $payload = $this->decode($request);

        if ($payload instanceof Response) {
            return $payload;
        }

        $date = $this->parseDate(\is_string($payload['date'] ?? null) ? $payload['date'] : '');

        if ($date === null) {
            return $this->error('The "date" field must be a valid YYYY-MM-DD date.', Response::HTTP_BAD_REQUEST);
        }

        $event->excludeDate($date);
        $this->entityManager->flush();

        return new JsonResponse($this->normalizer->normalize($event));
    }

    /**
     * Restores a previously excluded occurrence.
     */
    #[Route('/events/{id}/exclusions/{date}', name: 'calendar_api_event_include', requirements: ['id' => '\d+', 'date' => '\d{4}-\d{2}-\d{2}'], methods: ['DELETE'])]
    public function include(Request $request, CalendarEventInterface $event, string $date): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::EDIT, $event);

        if (($denied = $this->guardCsrf($request)) !== null) {
            return $denied;
        }

        $parsed = $this->parseDate($date);

        if ($parsed === null) {
            return $this->error('The date must be a valid YYYY-MM-DD date.', Response::HTTP_BAD_REQUEST);
        }

        $event->includeDate($parsed);
        $this->entityManager->flush();

        return new JsonResponse($this->normalizer->normalize($event));
    }

    /**
     * Builds the event form with its own CSRF check disabled: the API validates
     * CSRF from the X-CSRF-Token header instead, and no JSON client sends a
     * hidden form token.
     *
     * The `csrf_protection` option only exists when the form CSRF extension is
     * registered, which the presence of a token manager does not guarantee (the
     * Form component used standalone is one such case, framework.csrf_protection
     * disabled another). Passing an unknown option throws, so ask the resolver
     * whether it knows it.
     */
    private function createForm(CalendarEventInterface $event): FormInterface
    {
        $this->formCsrfOptionExists ??= $this->formRegistry
            ->getType(EventType::class)
            ->getOptionsResolver()
            ->isDefined('csrf_protection');

        // No form-level CSRF registered means there is nothing to disable.
        $options = $this->formCsrfOptionExists ? ['csrf_protection' => false] : [];

        return $this->formFactory->create(EventType::class, $event, $options);
    }

    private function guardCsrf(Request $request): ?JsonResponse
    {
        if ($this->csrf->isValid($request)) {
            return null;
        }

        return $this->error(
            sprintf('Invalid or missing "%s" header.', ApiCsrfValidator::HEADER),
            Response::HTTP_FORBIDDEN
        );
    }

    /**
     * @return array<string, mixed>|JsonResponse the decoded body, or the 400 to return
     */
    private function decode(Request $request): array|JsonResponse
    {
        $content = $request->getContent();

        if ($content === '') {
            return [];
        }

        try {
            $decoded = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->error('The request body must be valid JSON.', Response::HTTP_BAD_REQUEST);
        }

        if (!\is_array($decoded)) {
            return $this->error('The request body must be a JSON object.', Response::HTTP_BAD_REQUEST);
        }

        return $decoded;
    }

    private function parseDate(string $date): ?\DateTime
    {
        // "!" resets the time part to 00:00:00.
        $parsed = \DateTime::createFromFormat('!Y-m-d', $date);

        // createFromFormat rolls 2025-02-31 over to March; compare back to
        // reject a date that silently became another one.
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return null;
        }

        return $parsed;
    }

    private function validationFailed(FormInterface $form): JsonResponse
    {
        $violations = [];

        foreach ($form->getErrors(true) as $error) {
            $origin = $error->getOrigin();
            $violations[] = [
                'field' => $origin === null ? '' : $this->pathOf($origin),
                'message' => $error->getMessage(),
            ];
        }

        return new JsonResponse([
            'error' => 'Validation failed.',
            'violations' => $violations,
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * The dotted path of a field, relative to the root form.
     */
    private function pathOf(FormInterface $form): string
    {
        $segments = [];
        $current = $form;

        while (($parent = $current->getParent()) !== null) {
            $segments[] = $current->getName();
            $current = $parent;
        }

        return implode('.', array_reverse($segments));
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status);
    }
}
