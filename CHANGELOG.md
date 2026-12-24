# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.3.0] - 2026-12-24

**Upgrade if you use Symfony 8.2 or `calendar.security.private`, or if your
routes import `routing.controllers`, as Symfony does by default.** The details
are below.

### Security

- **Private calendars could be readable by every authenticated user.** With
  `calendar.security.private: true`, the bundle hides an event by comparing its
  owner to the current user. Two configurations made that comparison impossible
  or skipped it, and every event was then shown, without any warning:
  - an `event_class` that does not implement `CalendarEventOwnerInterface`,
    **including the bundled `Event`, which is the default**;
  - `calendar.security.owner_only: false`.

  Affected: 1.1.0, 1.1.1, 1.2.0 and 1.2.1. Applications that do not enable
  `private` are not affected. Both configurations now raise an exception when
  the container is built.
- **The JSON API was published without being imported.** The documentation says
  its routes only exist once `config/routes/api.yaml` is imported. They were in
  fact also loaded by `resource: routing.controllers`, which the default
  `config/routes.yaml` of a Symfony application contains. `calendar.security`
  did apply to them; without it, anyone able to reach
  `{prefix}/api/events` could read and change events.

  Affected: 1.1.0, 1.1.1, 1.2.0 and 1.2.1. **If you use the API without
  importing `api.yaml`, import it when upgrading.**
- The optional Bootstrap CDN files (`assets.include_cdn`, off by default) are
  now pinned with Subresource Integrity hashes.

### Added

- `calendar.color_scheme`: `light` (default), `dark`, or `auto` to follow the
  preference of the visitor.
- `calendar.drag_and_drop`: moves an event to another day, and to another hour
  in the week and day views. It is offered only on events the user may edit, and
  the new `POST {prefix}/{id}/move` route checks the same permission.
- `calendar.realtime`: refreshes every open calendar when an event changes,
  through Mercure. The message holds no event data. Needs
  `symfony/mercure-bundle` and `symfony/ux-turbo` 3.1 or higher.
- A Vue 3 component and a typed client for the JSON API, in `packages/vue`. It is
  a separate npm package with its own version, not part of the Composer one.
- `calendar.ical.sources`: shows external iCalendar URLs, such as a Google
  Calendar secret address, read-only in every view and in the JSON API.
- `calendar.ical.feed`: publishes the calendar as a token-protected iCalendar
  URL that Google Calendar, Apple Calendar and Outlook can subscribe to.
- Both are off by default and need `sabre/vobject`; sources also need
  `symfony/http-client`. See the README.
- `ExternalEventProviderInterface`, to plug in another source of read-only
  events, and `CalendarViewBuilder::findStoredEventsBetween()`.
- `SECURITY.md`.

### Fixed

- The `refresh()` method of the Stimulus controller did nothing until the user
  had navigated once. The bundle itself did not call it; your own code may.
- **The calendar had no JavaScript nor stylesheet on Symfony 8.2**, which moved
  AssetMapper to its own bundle: ours no longer registered its assets, and an
  application enabling the controller in `controllers.json` got an error 500.
  Affected: 0.1.2 to 1.2.1, when used with Symfony 8.2.
- The client-side form validation displayed its errors but let the form go
  through, in every version since 0.1.0: `turbo:submit-start` cannot be
  cancelled. The server-side validation always applied.
- `{prefix}/week/2025-02-31` displayed another week; impossible dates now
  return a 404.
- The dashboard widget lists applied their limit before the event filter, and
  could be empty for a user who had events.

### Changed

- `doctrine/orm` and `doctrine/doctrine-bundle` now require `^3.0`. The `^2.0`
  that was announced could never be installed alongside Symfony 8.
- CI covers PHP 8.5 and the previous majors of UX, EasyAdmin and sabre/vobject,
  checks for known vulnerabilities, and runs every week.

### Upgrading

- If the container now refuses `calendar.security.private`, your calendar was
  not private. Implement `CalendarEventOwnerInterface` on your own entity, or
  disable `private` if a shared calendar is what you want.
- If you override `_event.html.twig` **and** enable `ical.sources`, handle
  events without an id. Nothing changes otherwise.

## [1.2.1] - 2026-08-29

**No runtime change.** `src/` and `composer.json` are byte-identical to 1.2.0;
upgrading from it changes nothing in your application. This release exists so
that the published version corresponds to a green build.

### Fixed

- CI was red on the 1.2.0 commit. The new functional suite rendered EasyAdmin's
  own pages, and Twig compiles the attribute spread in its layout to
  `escape(...$attrs, "html", null, true)` — a positional argument after
  unpacking, which is invalid PHP. A compile error is fatal, so it killed the
  test process instead of failing a test. Those tests have been removed; the
  EasyAdmin coverage that matters here needs no rendering.

### Changed

- CI now also runs on tags (`v*`), not only on pushes to `main`. Until now no
  released version had ever been built by CI in its own right — the checks only
  ever ran against branch commits.

## [1.2.0] - 2026-08-29

Three defects that made the bundle unusable in a plain Symfony application.

**Every previously published version is affected — v0.1.0 through v1.1.1.** All
three date from the initial commit. If you run this bundle, upgrade; there is no
workaround for the second one short of adding the dependency yourself.

This is released as a minor rather than a patch. The fixes themselves are
bug fixes, but the release adds a required dependency, registers a Twig
extension the bundle did not register before, and widens two public setter
signatures. A patch release promises none of that changes, so calling it 1.1.2
would have been misleading.

### Who was affected

| Defect | Affected |
|--------|----------|
| Calendar pages returned 500 | Every application **without** EasyAdmin installed |
| Creating or editing an event crashed | Every application, unless `symfony/expression-language` happened to be installed |
| Empty date returned 500 instead of a validation error | Every application |

### Fixed

- **The calendar pages returned a 500 in any application without EasyAdmin.**
  The templates use `format_datetime` and `format_date` from `twig/intl-extra`.
  That package ships the filters but registers nothing — in Symfony, registering
  them is TwigExtraBundle's job. TwigExtraBundle was never a dependency of this
  bundle; it only ever arrived transitively, through
  `easycorp/easyadmin-bundle`, which is `require-dev`. So the filters resolved in
  this repository and in applications using EasyAdmin, and nowhere else.
  `IntlExtension` is now registered by the bundle when TwigExtraBundle is
  absent, and left alone when it is present, since Twig refuses the same
  extension class twice.
- **Creating or editing any event crashed**, through the Twig form and through
  the JSON API alike. `CalendarEventTrait` carries an `#[Assert\Expression]`
  constraint, and that constraint's constructor throws a `LogicException` unless
  `symfony/expression-language` is installed. It was never declared as a
  dependency, and was absent from this repository's own vendor tree. It is now
  in `require`.
- **Submitting a form with an empty date returned a 500** instead of a
  validation error. The form component maps `null` onto the entity before
  validation runs, and the trait's date setters were not nullable, so the
  `#[Assert\NotNull]` constraint on those properties could never fire.

### Changed

- `symfony/expression-language` `^8.0` is now a required dependency. Composer
  will install it on upgrade; no action is needed on your side.
- `CalendarEventTrait::setStartDate()` and `setEndDate()` now accept `null`.
  **`CalendarEventInterface` is unchanged** — PHP allows an implementation to
  widen a parameter type, so entities that implement the interface directly,
  without the trait, keep working untouched.

### Added

- A functional test suite (`tests/Functional/`) that boots a real Symfony
  kernel: the calendar pages, the Twig write path, the JSON API including the
  CSRF round-trip over a session cookie, and the EasyAdmin CRUD configuration.
  Rendering EasyAdmin's own pages is not covered: Twig compiles the attribute
  spread in its layout to invalid PHP, which is fatal rather than a test
  failure. That is an upstream Twig/EasyAdmin incompatibility this bundle does
  not influence.

### Why this went unnoticed

The suite had 276 tests and full CI, and none of it could see any of this. Every
test mocked the layer below the class under test, so no test ever assembled a
container, a router, Twig and Doctrine together — which is the only place these
defects exist. The dependency problems were masked further by `require-dev`:
EasyAdmin dragged in the very package whose absence broke everyone else.

The functional suite added in this release exists so that this class of defect
fails here rather than in your application.

## [1.1.1] - 2026-08-29

### Fixed

- `EventCrudController` no longer crashes the EasyAdmin index. `configureActions()`
  reorders the index page as `[DETAIL, EDIT, viewInCalendar, DELETE]`, but
  EasyAdmin's default index carries only `NEW`, `EDIT` and `DELETE` — reordering
  an action that is not on the page throws `InvalidArgumentException`, so the
  page died before rendering. The controller now adds `Action::DETAIL` to the
  index itself.

### Added

- Tests for `EventValueResolver`, `EventCrudController` and `CalendarField`,
  which had none, and for the `csrfToken` the read endpoint hands out — the one
  behaviour the whole JSON write flow depends on and which no test covered.

## [1.1.0] - 2026-08-09

Headless calendar and opt-in authorization.

Everything in this release is additive: no public method was removed or changed,
and every new constructor argument is optional and defaults to the previous
behaviour. **Upgrading from 1.0.x requires no change.**

### Added

#### Headless

- `CalendarViewBuilder` holds the whole calendar model — month grid, week/day
  columns, event lookup — with no dependency on HTTP, routing or Twig. Inject it
  to render the calendar yourself. `build($view, $date)` dispatches on the view;
  `buildMonth()`, `buildWeek()` and `buildDay()` are available directly.
- Read endpoint `GET {prefix}/api/events?view=&date=`, returning the same model
  the Twig views consume. Events are listed once under `events` and referenced by
  id elsewhere, so a multi-day event is not repeated on each day it spans.
- Write endpoints: `POST /api/events`, `PATCH`/`PUT /api/events/{id}`,
  `DELETE /api/events/{id}`, plus `POST /api/events/{id}/exclusions` and
  `DELETE /api/events/{id}/exclusions/{date}`. `PATCH` leaves omitted fields
  untouched, `PUT` replaces the event. Validation failures answer `422` with the
  offending field names.
- Write payloads are submitted to the existing `EventType` rather than
  deserialized separately, so an application that customized its form or its
  `event_class` keeps the same fields and constraints in the API.
- `CalendarEventNormalizerInterface` and its default implementation, so the JSON
  payload can be decorated to expose your own fields.
- `calendar.api.csrf` (default `true`): the write endpoints expect a single token
  in the `X-CSRF-Token` header, handed out by the read endpoint under
  `csrfToken`. Set it to `false` behind a stateless firewall, where CSRF does not
  apply.

  > The API routes are **not** part of `config/routes/calendar.yaml`. Import
  > `@CalendarBundle/config/routes/api.yaml` to enable them: upgrading the bundle
  > must never start publishing event data.

#### Authorization

- `calendar.security` (default `enabled: false`) and `CalendarEventVoter`,
  enforcing `CALENDAR_EVENT_VIEW`, `CALENDAR_EVENT_CREATE`, `CALENDAR_EVENT_EDIT`
  and `CALENDAR_EVENT_DELETE` across the Twig controllers and the JSON API.
  Supports a required role per action and an `admin_role` bypass.
- `CalendarEventOwnerInterface`: with `owner_only` (default `true`), an event
  implementing it is editable and deletable by its owner only. Ownership gates
  writing, so shared read-only calendars keep working.
- `calendar.security.private` turns the calendar into a per-user one: `VIEW`
  becomes owner-gated and a voter-backed `CalendarEventFilterInterface` removes
  non-viewable events from every model — Twig, JSON, or your own controller.
  Alias the interface to filter on something else, such as a team or a tenant.
- `EventAccessChecker`, the single entry point the controllers use. It grants
  everything while `calendar.security` is disabled, so the bundle still runs
  without SecurityBundle installed.

#### Other

- `calendar.timezone`, deciding which day is "today". Defaults to PHP's.

### Changed

- The EasyAdmin `EventCrudController` and `CalendarDashboardWidget` now enforce
  the calendar attributes when `calendar.security` is enabled. Both stay
  permissive while it is disabled, since the attributes would otherwise match no
  voter and lock the admin out.
- `CalendarDashboardWidget` is registered as a service by the bundle, so it
  actually receives the access checker. An application registering it by hand
  would otherwise get the permissive defaults and enforce nothing.
- `CalendarController` no longer builds the calendar itself; it delegates to
  `CalendarViewBuilder` and keeps only what needs a router (`nav`, `view_links`).

### Fixed

- **Excluded dates were filtered in the Twig templates only**, so the "excluded"
  state was a rendering artifact: any non-Twig consumer received occurrences the
  user had explicitly removed. The filter now lives in the domain and applies to
  every consumer.
- **Editing, excluding a date from and deleting an event only verified a CSRF
  token**, which proves the request came from the application, not that its
  author may act on that event. Any authenticated user could delete anyone's
  events by posting to `/{id}`. Fixed by `calendar.security`, which is opt-in —
  enabling it silently would change behaviour for every existing application.
- **The EasyAdmin dashboard widget queried the repository directly**, so a
  dashboard reachable by a non-admin role exposed every event's title and
  schedule whatever `calendar.security` said.
- **"Today" was computed from the server timezone**, so a JSON client in another
  zone saw the wrong day highlighted. `calendar.timezone` now drives it, and the
  API payload reports the zone it used.

### Security

- Bumped `easycorp/easyadmin-bundle` in the lock file, which `composer audit`
  flagged for a stored XSS advisory
  ([GHSA-8559-gwj3-q37r](https://github.com/EasyCorp/EasyAdminBundle/security/advisories/GHSA-8559-gwj3-q37r),
  affecting `>=5.0.0,<5.0.13`). Development dependency only.

### Known limitations

- The dashboard widget's statistics are SQL aggregates and cannot go through the
  event filter: under `private`, the listed events are filtered but the totals
  still count every event. Scope them in your own repository
  (`calendar.event_class`) if the numbers themselves are sensitive.
- `CalendarViewBuilder` enforces no authorization on its own — that lives at the
  HTTP boundary, which is what keeps the service reusable. A controller of your
  own must call `EventAccessChecker`. The `private` filter is the exception: it
  applies inside the builder and protects every consumer.

## Earlier releases

Releases before 1.1.0 predate this file. Notable milestones, from the tags:

- **1.0.5** (2026-07-21) — `data_class` wiring, Doctrine mapping and EasyAdmin
  CRUD entity fixes.
- **1.0.3** (2026-06-01) — requirements raised to Symfony 8 and PHP 8.4. This is
  the last release with a breaking change; note that `EventType` now requires the
  configured `calendar.event_class` to be passed explicitly.
- **1.0.0** (2026-05-31) — custom entity and i18n fixes.

See the [releases](https://github.com/JsD3v/ux-calendar-bundle/releases) for the
full list.

[1.1.0]: https://github.com/JsD3v/ux-calendar-bundle/compare/v1.0.5...v1.1.0
