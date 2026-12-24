<?php

namespace JeanSebastienChristophe\CalendarBundle\Controller;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Form\EventType;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use JeanSebastienChristophe\CalendarBundle\Security\EventAccessChecker;
use JeanSebastienChristophe\CalendarBundle\Service\CalendarViewBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('%calendar.route_prefix%')]
class CalendarController extends AbstractController
{
    private readonly CalendarViewBuilder $viewBuilder;
    private readonly EventAccessChecker $accessChecker;

    /**
     * @param array{enabled: string[], default: string} $views
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly string $eventClass,
        private readonly array $views = ['enabled' => ['month'], 'default' => 'month'],
        ?CalendarViewBuilder $viewBuilder = null,
        ?EventAccessChecker $accessChecker = null,
        private readonly bool $dragAndDrop = false,
        private readonly ?ValidatorInterface $validator = null,
    ) {
        // Both collaborators stay optional so the controller keeps its
        // historical signature; the container always injects the real services.
        $this->viewBuilder = $viewBuilder ?? new CalendarViewBuilder($entityManager, $eventClass, $views);
        // A checker built without an authorization checker grants everything,
        // which is the behaviour when calendar.security is left disabled.
        $this->accessChecker = $accessChecker ?? new EventAccessChecker();
    }

    #[Route('', name: 'calendar_index', methods: ['GET'])]
    public function index(): Response
    {
        // Honour the configured default view (calendar.views.default).
        return $this->redirectToView($this->normalizeView($this->views['default'] ?? 'month'), new \DateTime('today'));
    }

    #[Route('/{year}/{month}', name: 'calendar_month', requirements: ['year' => '\d{4}', 'month' => '\d{2}'], methods: ['GET'])]
    public function month(string $year, string $month): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::VIEW);

        // The route enforces digits via requirements; cast here because a
        // zero-padded month like "05" is rejected by FILTER_VALIDATE_INT
        // when the argument is typed `int`.
        $year = (int) $year;
        $month = (int) $month;

        if ($month < 1 || $month > 12) {
            throw $this->createNotFoundException('Mois invalide');
        }

        return $this->render(
            '@Calendar/calendar/index.html.twig',
            $this->buildFrameContext('month', new \DateTime(sprintf('%d-%02d-01', $year, $month)))
        );
    }

    #[Route('/week/{date}', name: 'calendar_week', requirements: ['date' => '\d{4}-\d{2}-\d{2}'], methods: ['GET'])]
    public function week(string $date): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::VIEW);

        return $this->render(
            '@Calendar/calendar/index.html.twig',
            $this->buildFrameContext('week', $this->parseDate($date))
        );
    }

    #[Route('/day/{date}', name: 'calendar_day', requirements: ['date' => '\d{4}-\d{2}-\d{2}'], methods: ['GET'])]
    public function day(string $date): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::VIEW);

        return $this->render(
            '@Calendar/calendar/index.html.twig',
            $this->buildFrameContext('day', $this->parseDate($date))
        );
    }

    #[Route('/new', name: 'calendar_event_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::CREATE);

        $view = $this->normalizeView((string) $request->query->get('view', 'month'));

        // Créer une instance de l'entité configurée
        $event = new ($this->eventClass)();

        if (!$event instanceof CalendarEventInterface) {
            throw new \RuntimeException(
                'Event class must implement CalendarEventInterface'
            );
        }

        // Pré-remplir avec les paramètres de la requête (date/heure cliquée)
        if ($request->query->has('date')) {
            try {
                $date = new \DateTime($request->query->get('date'));
                $event->setStartDate($date);
                $event->setEndDate((clone $date)->modify('+1 hour'));
            } catch (\Exception $e) {
                // Date invalide, utiliser la date du jour
                $date = new \DateTime();
                $event->setStartDate($date);
                $event->setEndDate((clone $date)->modify('+1 hour'));
                $this->addFlash('warning', 'calendar.flash.invalid_date');
            }
        }

        $form = $this->createForm(EventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($event);
            $this->entityManager->flush();

            $eventDate = \DateTime::createFromInterface($event->getStartDate());

            // Si la requête vient de Turbo, on renvoie un Stream
            if ($this->isTurboStreamRequest($request)) {
                return $this->turboStream('@Calendar/calendar/stream/created.stream.html.twig', $view, $eventDate, [
                    'event' => $event,
                ]);
            }

            $this->addFlash('success', 'calendar.flash.created');
            return $this->redirectToView($view, $eventDate);
        }

        return $this->render('@Calendar/calendar/new.html.twig', [
            'event' => $event,
            'form' => $form,
            'view' => $view,
        ]);
    }

    #[Route('/{id}/edit', name: 'calendar_event_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, CalendarEventInterface $event): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::EDIT, $event);

        $view = $this->normalizeView((string) $request->query->get('view', 'month'));

        $form = $this->createForm(EventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $eventDate = \DateTime::createFromInterface($event->getStartDate());

            // Si la requête vient de Turbo, on renvoie un Stream
            if ($this->isTurboStreamRequest($request)) {
                return $this->turboStream('@Calendar/calendar/stream/updated.stream.html.twig', $view, $eventDate, [
                    'event' => $event,
                ]);
            }

            $this->addFlash('success', 'calendar.flash.updated');
            return $this->redirectToView($view, $eventDate);
        }

        return $this->render('@Calendar/calendar/edit.html.twig', [
            'event' => $event,
            'form' => $form,
            'view' => $view,
        ]);
    }

    #[Route('/{id}/exclude/{date}', name: 'calendar_event_exclude_date', methods: ['POST'])]
    public function excludeDate(Request $request, CalendarEventInterface $event, string $date): Response
    {
        // Removing an occurrence mutates the event: it is an edit.
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::EDIT, $event);

        // Valider le token CSRF
        if (!$this->isCsrfTokenValid('exclude' . $event->getId() . $date, $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }

        // Valider et parser la date
        $dateToExclude = $this->parseDate($date);

        // Exclure la date
        $event->excludeDate($dateToExclude);
        $this->entityManager->flush();

        // Si la requête vient de Turbo, on renvoie un Stream
        if ($this->isTurboStreamRequest($request)) {
            $response = $this->render('@Calendar/calendar/stream/date_excluded.stream.html.twig', [
                'eventId' => $event->getId(),
                'excludedDate' => $date,
            ]);
            $response->headers->set('Content-Type', 'text/vnd.turbo-stream.html');
            return $response;
        }

        $this->addFlash('success', 'calendar.flash.date_excluded');
        return $this->redirectToView(
            $this->normalizeView((string) $request->query->get('view', 'month')),
            $dateToExclude
        );
    }

    /**
     * Moves an event by a number of days, and hours for a timed one.
     *
     * The browser sends an offset rather than new dates: it only knows the
     * cell an event was dragged from, not when a multi-day event starts.
     */
    #[Route('/{id}/move', name: 'calendar_event_move', methods: ['POST'])]
    public function move(Request $request, CalendarEventInterface $event): Response
    {
        if (!$this->dragAndDrop) {
            throw $this->createNotFoundException('Drag and drop is disabled.');
        }

        $this->accessChecker->denyUnlessGranted(CalendarPermissions::EDIT, $event);

        if (!$this->isCsrfTokenValid('calendar_move', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }

        $days = filter_var($request->request->getString('days', '0'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => -3660, 'max_range' => 3660]]);
        $hours = filter_var($request->request->getString('hours', '0'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => -23, 'max_range' => 23]]);

        if ($days === false || $hours === false || $event->getStartDate() === null || $event->getEndDate() === null) {
            return new Response('', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($event->isAllDay()) {
            $hours = 0;
        }

        $event->setStartDate($this->shift($event->getStartDate(), $days, $hours));
        $event->setEndDate($this->shift($event->getEndDate(), $days, $hours));

        // The excluded days belong to the event: they move along with it.
        if ($days !== 0 && $event->getExcludedDates() !== []) {
            $event->setExcludedDates(array_map(
                static fn (string $date) => (new \DateTimeImmutable($date))->modify(sprintf('%+d days', $days))->format('Y-m-d'),
                $event->getExcludedDates()
            ));
        }

        if ($this->validator !== null && \count($this->validator->validate($event)) > 0) {
            return new Response('', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    /**
     * Shifts the wall-clock time, so an event at 10:00 stays at 10:00 across a
     * daylight saving change. Returns a new object: Doctrine compares dates by
     * reference and would not notice one modified in place.
     */
    private function shift(\DateTimeInterface $date, int $days, int $hours): \DateTimeInterface
    {
        $shifted = $date instanceof \DateTimeImmutable ? $date : \DateTime::createFromInterface($date);
        $shifted = $shifted->modify(sprintf('%+d days', $days));

        return $shifted->setTime((int) $shifted->format('G') + $hours, (int) $shifted->format('i'), (int) $shifted->format('s'));
    }

    #[Route('/{id}', name: 'calendar_event_delete', methods: ['POST', 'DELETE'])]
    public function delete(Request $request, CalendarEventInterface $event): Response
    {
        $this->accessChecker->denyUnlessGranted(CalendarPermissions::DELETE, $event);

        // Support both DELETE and POST with _method=DELETE
        if ($this->isCsrfTokenValid('delete'.$event->getId(), $request->request->get('_token'))) {
            // Sauvegarder les données avant suppression (car l'ID sera perdu après flush)
            $eventId = $event->getId();
            $eventDate = \DateTime::createFromInterface($event->getStartDate());

            $this->entityManager->remove($event);
            $this->entityManager->flush();

            // Si la requête vient de Turbo, on renvoie un Stream
            if ($this->isTurboStreamRequest($request)) {
                $response = $this->render('@Calendar/calendar/stream/deleted.stream.html.twig', [
                    'eventId' => $eventId,
                ]);
                $response->headers->set('Content-Type', 'text/vnd.turbo-stream.html');
                return $response;
            }

            $this->addFlash('success', 'calendar.flash.deleted');

            // Rediriger vers la vue de l'événement supprimé pour conserver le contexte
            return $this->redirectToView(
                $this->normalizeView((string) $request->query->get('view', 'month')),
                $eventDate
            );
        }

        return $this->redirectToRoute('calendar_index');
    }

    /**
     * Vérifie si la requête accepte les Turbo Streams
     */
    private function isTurboStreamRequest(Request $request): bool
    {
        return str_contains($request->headers->get('Accept', ''), 'text/vnd.turbo-stream.html');
    }

    /**
     * Rend un Turbo Stream qui rafraîchit la frame du calendrier pour la vue
     * et la date données (le template inclut `_calendar_frame.html.twig`).
     *
     * @param array<string, mixed> $extra
     */
    private function turboStream(string $template, string $view, \DateTime $date, array $extra = []): Response
    {
        $response = $this->render($template, $this->buildFrameContext($view, $date) + $extra);
        $response->headers->set('Content-Type', 'text/vnd.turbo-stream.html');

        return $response;
    }

    private function redirectToView(string $view, \DateTimeInterface $date): Response
    {
        return match ($view) {
            'week' => $this->redirectToRoute('calendar_week', ['date' => $date->format('Y-m-d')]),
            'day' => $this->redirectToRoute('calendar_day', ['date' => $date->format('Y-m-d')]),
            default => $this->redirectToRoute('calendar_month', [
                'year' => $date->format('Y'),
                'month' => $date->format('m'),
            ]),
        };
    }

    /**
     * Narrows a requested view to an enabled one, else to the default view.
     */
    private function normalizeView(string $view): string
    {
        return $this->viewBuilder->normalizeView($view);
    }

    private function parseDate(string $date): \DateTime
    {
        // "!" resets the time part to 00:00:00.
        $parsed = \DateTime::createFromFormat('!Y-m-d', $date);

        // createFromFormat rolls 2025-02-31 over to March; compare back to
        // reject a date that silently became another one.
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw $this->createNotFoundException('Date invalide');
        }

        return $parsed;
    }

    /**
     * Assembles the shared template context: the domain model produced by the
     * view builder, plus the navigation URLs which only a controller can
     * generate.
     *
     * @return array<string, mixed>
     */
    private function buildFrameContext(string $view, \DateTime $date): array
    {
        $view = $this->normalizeView($view);

        return [
            'current_view' => $view,
            'current_date' => $date,
            'enabled_views' => $this->viewBuilder->enabledViews(),
            'nav' => $this->buildNav($view, $date),
            'view_links' => $this->buildViewLinks($date),
        ] + $this->viewBuilder->build($view, $date);
    }

    /**
     * @return array{prev: string, next: string, today: string}
     */
    private function buildNav(string $view, \DateTime $date): array
    {
        $today = new \DateTime('today');

        return match ($view) {
            'week' => [
                'prev' => $this->generateUrl('calendar_week', ['date' => (clone $date)->modify('-7 days')->format('Y-m-d')]),
                'next' => $this->generateUrl('calendar_week', ['date' => (clone $date)->modify('+7 days')->format('Y-m-d')]),
                'today' => $this->generateUrl('calendar_week', ['date' => $today->format('Y-m-d')]),
            ],
            'day' => [
                'prev' => $this->generateUrl('calendar_day', ['date' => (clone $date)->modify('-1 day')->format('Y-m-d')]),
                'next' => $this->generateUrl('calendar_day', ['date' => (clone $date)->modify('+1 day')->format('Y-m-d')]),
                'today' => $this->generateUrl('calendar_day', ['date' => $today->format('Y-m-d')]),
            ],
            default => [
                'prev' => $this->generateUrl('calendar_month', $this->yearMonth((clone $date)->modify('first day of -1 month'))),
                'next' => $this->generateUrl('calendar_month', $this->yearMonth((clone $date)->modify('first day of +1 month'))),
                'today' => $this->generateUrl('calendar_month', $this->yearMonth($today)),
            ],
        };
    }

    /**
     * @return array<string, string> view name => URL centred on $date
     */
    private function buildViewLinks(\DateTime $date): array
    {
        return [
            'month' => $this->generateUrl('calendar_month', $this->yearMonth($date)),
            'week' => $this->generateUrl('calendar_week', ['date' => $date->format('Y-m-d')]),
            'day' => $this->generateUrl('calendar_day', ['date' => $date->format('Y-m-d')]),
        ];
    }

    /**
     * @return array{year: string, month: string}
     */
    private function yearMonth(\DateTimeInterface $date): array
    {
        return ['year' => $date->format('Y'), 'month' => $date->format('m')];
    }
}
