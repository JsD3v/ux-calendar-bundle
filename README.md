# CalendarBundle for Symfony 8

[![Tests](https://github.com/JsD3v/ux-calendar-bundle/actions/workflows/test.yml/badge.svg)](https://github.com/JsD3v/ux-calendar-bundle/actions/workflows/test.yml)
[![PHPStan](https://github.com/JsD3v/ux-calendar-bundle/actions/workflows/phpstan.yml/badge.svg)](https://github.com/JsD3v/ux-calendar-bundle/actions/workflows/phpstan.yml)

A lightweight calendar bundle for Symfony 8, built on Turbo, Stimulus and AssetMapper. It provides month, week and day views, event management forms and EasyAdmin helpers, without a heavy JavaScript dependency such as FullCalendar. No third-party CDNs are loaded by default.

## Compatibility

- PHP >= 8.4
- Symfony FrameworkBundle, Form, Validator, TwigBundle, Console, Translation and AssetMapper `^8.0`
- Symfony UX Turbo and Stimulus Bundle `^2.0|^3.0`
- `twig/intl-extra` `^3.0`, for the localized date formatting
- Doctrine ORM `^3.0` and DoctrineBundle `^3.0`
- EasyAdmin `^4.0|^5.0`, optional, for the admin panel
- Symfony UX ChartJS `^2.0|^3.0`, optional, for the dashboard charts
- `sabre/vobject` `^4.5.6|^5.0`, optional, for the iCalendar exchange

## Features

- Month, week and day views with a built-in switcher and Turbo Streams updates
- Shared or per-user calendars, with a configurable timezone
- Week and day views rendered as an hourly grid (0:00–23:00 slots), plus an "all-day" row
- Create, edit, delete and one-off date exclusion
- Ready-to-use `Event` entity
- `CalendarEventInterface` and `CalendarEventRepositoryInterface` contracts for custom entities
- `CalendarEventTrait` to reuse the common Doctrine mapping
- Headless usage: the calendar model is built by a standalone service, with an optional JSON API for reading and writing
- Optional authorization through a dedicated voter: roles, per-owner restriction and per-user (private) calendars
- Optional iCalendar exchange: a feed Google Calendar, Apple Calendar and Outlook can subscribe to, and external calendars shown read-only
- Light, dark or automatic color scheme
- Optional drag and drop, and optional real-time refresh through Mercure
- Bootstrap theme by default, with `default` and `tailwind` variants and optional automatic detection
- Optional EasyAdmin CRUD, calendar field and dashboard widget

## Installation

```bash
composer require jean-sebastien-christophe/ux-calendar-bundle
```

Register the bundle in `config/bundles.php`:

```php
JeanSebastienChristophe\CalendarBundle\CalendarBundle::class => ['all' => true],
```

Declare the routes — the bundle ships no Flex recipe, so nothing is auto-loaded:

```yaml
# config/routes.yaml
calendar_bundle:
    resource: '@CalendarBundle/config/routes/calendar.yaml'
```

> If your `config/routes.yaml` imports `routing.controllers`, as Symfony does by
> default, these pages are already published at `/events` without this import.
> Enable [`calendar.security`](#security) if they must not be public. The JSON API
> and the iCalendar feed always need their own import.

The default route is `/events`. To use `/calendar` instead, create `config/packages/calendar.yaml`:

```yaml
calendar:
    theme: bootstrap
    timezone: Europe/Paris   # decides which day is "today"; defaults to PHP's
    assets:
        include_cdn: false
    route_prefix: /calendar
    views:
        enabled: [month, week, day]
        default: month
    features:
        all_day_events: true
        colors: true
```

The bundle registers the Doctrine mapping for its own `Event` entity (table `calendar_events`), so it is picked up by the schema tools out of the box. Create and apply the migration:

```bash
php bin/console make:migration
php bin/console doctrine:migrations:migrate
php bin/console cache:clear
```

The CSS assets are exposed through AssetMapper. No `assets:install` command is required.

The default theme is `bootstrap`, to stay consistent with EasyAdmin and the classes used by the templates. The `bootstrap.css` theme only maps the `--bs-*` variables: **Bootstrap itself must therefore be loaded**, otherwise the classes (`btn`, `container`, `alert`, …) used in the templates are left unstyled. There are two ways to provide it:

1. **Through your application's AssetMapper (recommended).** The calendar's standalone pages automatically render `importmap('app')` (see the Stimulus section). If your `importmap.php` imports Bootstrap (for example `import 'bootstrap/dist/css/bootstrap.min.css'` in `assets/app.js`), it is loaded on `/events` with nothing else to do.

2. **Through the Bootstrap CDN**, useful for a standalone rendering when the application does not embed Bootstrap:

```yaml
calendar:
    theme: bootstrap
    assets:
        include_cdn: true
```

The `tailwind`, `default` and `auto` themes remain available through `calendar.theme`.

## Stimulus

The Stimulus controller is exposed as a Symfony UX controller. Enable it in `assets/controllers.json`:

```json
{
    "controllers": {
        "@jean-sebastien-christophe/ux-calendar-bundle": {
            "calendar": {
                "enabled": true,
                "fetch": "eager"
            }
        }
    }
}
```

Your application must start StimulusBundle, for example in `assets/bootstrap.js`:

```javascript
import { startStimulusApp } from '@symfony/stimulus-bundle';

startStimulusApp();
```

The calendar's standalone pages (the `@Calendar/calendar/base.html.twig` layout) **automatically** render the `importmap('app')` entrypoint. This is what loads, on `/events`, both the `calendar` Stimulus controller and your application's assets (including Bootstrap if it is in your `importmap.php`). Your application must therefore expose an entrypoint named `app` (the Symfony default).

If your entrypoint has a different name, override the `importmap` block by creating `templates/bundles/CalendarBundle/calendar/base.html.twig`:

```twig
{% extends '@Calendar/calendar/base.html.twig' %}

{% block importmap %}
    {{ importmap('my_entrypoint') }}
{% endblock %}
```

To embed the calendar in your own layout (instead of the standalone page), override the same template so that it extends your application's layout:

```twig
{# templates/bundles/CalendarBundle/calendar/base.html.twig #}
{% extends 'base.html.twig' %}

{% block body %}
    {{ calendar_theme_css()|raw }}
    {% block calendar_body %}{% endblock %}
{% endblock %}
```

Then open `/events`, or `/calendar` if you configured `route_prefix: /calendar`.

## Exposed routes

`{prefix}` defaults to `/events`.

| Method | Route | Name | Description |
|--------|-------|------|-------------|
| GET | `{prefix}` | `calendar_index` | Redirects to the default view (`views.default`) |
| GET | `{prefix}/{year}/{month}` | `calendar_month` | Renders the monthly calendar |
| GET | `{prefix}/week/{date}` | `calendar_week` | Renders the week containing `{date}` (`Y-m-d`) |
| GET | `{prefix}/day/{date}` | `calendar_day` | Renders the `{date}` day (`Y-m-d`) |
| GET, POST | `{prefix}/new` | `calendar_event_new` | Renders the form and creates the event |
| GET, POST | `{prefix}/{id}/edit` | `calendar_event_edit` | Renders the form and updates the event |
| POST | `{prefix}/{id}/exclude/{date}` | `calendar_event_exclude_date` | Excludes a date for an event |
| POST | `{prefix}/{id}/move` | `calendar_event_move` | Moves an event by `days` and `hours`; 404 unless `calendar.drag_and_drop` is enabled |
| POST, DELETE | `{prefix}/{id}` | `calendar_event_delete` | Deletes the event |

The iCalendar feed adds one, only if you import it (see [Subscribing to your calendar](#subscribing-to-your-calendar)):

| Method | Route | Name | Description |
|--------|-------|------|-------------|
| GET | `{prefix}/feed/{token}.ics` | `calendar_ical_feed` | Returns the calendar as iCalendar |

The JSON API adds these routes, only if you import it (see [Headless usage](#headless-usage)):

| Method | Route | Name | Description |
|--------|-------|------|-------------|
| GET | `{prefix}/api/events` | `calendar_api_events` | Returns the calendar model as JSON |
| POST | `{prefix}/api/events` | `calendar_api_event_create` | Creates an event |
| PATCH, PUT | `{prefix}/api/events/{id}` | `calendar_api_event_update` | Updates an event |
| DELETE | `{prefix}/api/events/{id}` | `calendar_api_event_delete` | Deletes an event |
| POST | `{prefix}/api/events/{id}/exclusions` | `calendar_api_event_exclude` | Excludes one occurrence |
| DELETE | `{prefix}/api/events/{id}/exclusions/{date}` | `calendar_api_event_include` | Restores an excluded occurrence |

## Headless usage

The calendar model — the monthly grid, the week/day columns, the events of each
day — is built by `CalendarViewBuilder`, a service that depends on neither HTTP,
routing nor Twig. Excluded dates are filtered there, so every consumer sees the
same calendar.

```mermaid
flowchart TD
    DB[(calendar_events)]
    REPO["Repository<br/>findByMonth<br/>findByDateRange"]
    FILTER["CalendarEventFilterInterface<br/>only when security.private"]
    BUILDER["CalendarViewBuilder<br/>the single source"]

    TWIG["Bundled Twig views<br/>month, week, day"]
    API["JSON API<br/>/api/events"]
    OWN["Your own controller<br/>dashboard, export"]

    GUARD1{{"EventAccessChecker"}}
    GUARD2{{"EventAccessChecker"}}
    GUARD3{{"you call it yourself"}}

    DB --> REPO --> BUILDER
    FILTER -.-> BUILDER
    BUILDER --> GUARD1 --> TWIG
    BUILDER --> GUARD2 --> API
    BUILDER -.-> GUARD3 -.-> OWN

    style BUILDER fill:#3788d8,stroke:#1b5e9e,color:#fff
    style FILTER fill:#fff3cd,stroke:#c9a227,color:#000
    style GUARD3 stroke-dasharray: 4 3
```

The two guards worth noticing are at different heights. `EventAccessChecker`
sits **below** the builder, once per consumer — so it is the consumer that
carries it, and the third branch is dashed because that one is yours to wire.
The filter sits **above** the builder, so `security.private` is the only check
none of the three can skip.

### Using the service directly

Inject it wherever you need a calendar, and render it however you want:

```php
use JeanSebastienChristophe\CalendarBundle\Service\CalendarViewBuilder;

public function __construct(private readonly CalendarViewBuilder $calendar)
{
}

public function dashboard(): Response
{
    $model = $this->calendar->build('week', new \DateTimeImmutable('today'));

    // $model['day_columns'][0]['hours'][14] => the events starting at 14:00
    // $model['events']                      => the flat list for the range

    return $this->render('dashboard.html.twig', $model);
}
```

`build()` dispatches on the (normalized) view; `buildMonth()`, `buildWeek()` and
`buildDay()` are available when you already know which one you want. The
returned keys are `year`/`month`/`calendar_data`/`events` for a month,
`week_start`/`week_end`/`day_columns`/`events` for a week, and
`day_columns`/`events` for a day.

Navigation URLs (`nav`, `view_links`) are **not** part of the model: only a
controller can generate them, and a headless front-end builds its own.

> **Authorization lives at the HTTP boundary, not in the builder.** That is what
> keeps the service reusable, but it means a controller of your own calling
> `CalendarViewBuilder` directly enforces nothing. Inject `EventAccessChecker`
> and call `denyUnlessGranted()` yourself, as the bundle's controllers do.
> `calendar.security.private` is the exception: the per-event filter it installs
> applies inside the builder, so it protects every consumer.

### JSON API

The API routes are not part of `config/routes/calendar.yaml`, because upgrading
the bundle must never start publishing your events. Import them explicitly:

```yaml
# config/routes.yaml
calendar_bundle_api:
    resource: '@CalendarBundle/config/routes/api.yaml'
```

> **Warning.** Authorization is opt-in as well (see [Security](#security)).
> Importing these routes without enabling `calendar.security` makes your events
> readable by anyone who can reach the URL.

```
GET {prefix}/api/events?view=month&date=2025-01-15
```

`view` falls back to the default view when absent or disabled; `date` defaults
to today — resolved in `calendar.timezone`, not the server's — and answers `400`
when it is not a valid `Y-m-d` date. The payload echoes the `timezone` it used,
so a client can tell which day the `isToday` flags refer to. Events are
listed once under `events` and referenced by id everywhere else, so a multi-day
event is not repeated on each day it spans:

Below is a real response, trimmed to two weeks of the grid. The calendar holds
two events: a one-hour meeting on 15 January, and a three-day fair spanning the
15th to the 17th.

```json
{
  "view": "month",
  "date": "2025-01-15",
  "enabledViews": ["month", "week", "day"],
  "timezone": "Europe/Paris",
  "events": [
    {
      "id": 7,
      "title": "Réunion",
      "description": null,
      "start": "2025-01-15T10:00:00+01:00",
      "end": "2025-01-15T11:00:00+01:00",
      "allDay": false,
      "color": "#3788d8"
    },
    {
      "id": 8,
      "title": "Salon",
      "description": "Hall 3",
      "start": "2025-01-15T00:00:00+01:00",
      "end": "2025-01-17T23:59:59+01:00",
      "allDay": true,
      "color": "#e67e22"
    }
  ],
  "year": 2025,
  "month": 1,
  "weeks": [
    [null, null,
      {"date": "2025-01-01", "day": 1, "isToday": false, "events": []},
      {"date": "2025-01-02", "day": 2, "isToday": false, "events": []}
    ],
    [
      {"date": "2025-01-13", "day": 13, "isToday": false, "events": []},
      {"date": "2025-01-14", "day": 14, "isToday": false, "events": []},
      {"date": "2025-01-15", "day": 15, "isToday": false, "events": [7, 8]},
      {"date": "2025-01-16", "day": 16, "isToday": false, "events": [8]},
      {"date": "2025-01-17", "day": 17, "isToday": false, "events": [8]}
    ]
  ],
  "csrfToken": "a3f1c9e2b7d4"
}
```

The event objects are exactly the seven fields `CalendarEventInterface`
guarantees — `id`, `title`, `description`, `start`, `end`, `allDay`, `color` —
and nothing else, unless you decorate the normalizer (see below).

Note how event `8` appears in `weeks` on three separate days but only once in
`events`: the grid holds **ids**, the flat list holds the objects. Leading and
trailing cells of the grid are `null`, not empty objects, so a client can tell
padding from a real day.

`csrfToken` is the token the write endpoints expect back; it is absent when
`calendar.api.csrf` is `false` (see [CSRF](#csrf-on-the-write-endpoints)).

A week answers `days[]` (seven entries) plus `range`; a day answers a
single-entry `days[]`. Each day carries `allDay` and `hours`, and both hold ids
like the month grid does:

```json
{
  "view": "week",
  "range": {"start": "2025-01-13", "end": "2025-01-19"},
  "days": [
    {
      "date": "2025-01-15",
      "isToday": false,
      "allDay": [8],
      "hours": [[], [], [], [], [], [], [], [], [], [], [7], [], []]
    }
  ]
}
```

`hours` always has 24 slots, indexed `0`–`23`; the excerpt above is cut after
the eleventh. The meeting starting at 10:00 sits in `hours[10]`, while the
all-day fair sits in `allDay` rather than in any slot.

> **The offset in `start`/`end` is the stored one, not `calendar.timezone`.**
> The normalizer formats whatever `DateTime` the entity holds. `calendar.timezone`
> decides which day is "today" and how a missing `date` parameter is resolved —
> it does not convert the events. Keep your stored dates in one zone and the two
> will agree; the payload echoes `timezone` so a client can tell which zone the
> `isToday` flags refer to.

To expose your own fields, decorate the normalizer:

```yaml
services:
    App\Calendar\MyEventNormalizer:
        decorates: JeanSebastienChristophe\CalendarBundle\Serializer\CalendarEventNormalizer
```

### Writing through the API

The write endpoints submit their payload to the same `EventType` the Twig UI
uses, so an application that customized its form or its `event_class` gets the
same fields and the same validation constraints here. Send the field names of
the form:

```js
await fetch('/events/api/events', {
    method: 'POST',
    credentials: 'include',
    headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken,       // see below
    },
    body: JSON.stringify({
        title: 'Réunion',
        startDate: '2025-01-15T10:00:00+01:00',
        endDate: '2025-01-15T11:00:00+01:00',
        allDay: false,
        description: null,
        color: '#ff0000',
    }),
});
```

Dates are accepted in the format the API emits (RFC 3339 with an offset), and
also without an offset or with `Z`. What you read back can always be sent back.

| Situation | Answer |
|-----------|--------|
| Created | `201` + the normalized event |
| Updated | `200` + the normalized event |
| Deleted | `204`, no body |
| Body is malformed JSON, or decodes to a scalar | `400` |
| Exclusion date is absent or not `YYYY-MM-DD` | `400` |
| Validation failed, or the body carries unknown fields | `422` + `violations[]` |
| Missing or invalid CSRF token | `403` |
| Denied by the voter | `403` |

An empty body is read as `{}`, which makes `PATCH` with no fields a no-op rather
than an error.

`PATCH` leaves the fields you omit untouched; `PUT` replaces the event, so an
omitted field is cleared. A validation failure lists the offending fields:

```json
{
  "error": "Validation failed.",
  "violations": [
    {"field": "startDate", "message": "Please enter a valid date and time."}
  ]
}
```

### CSRF on the write endpoints

The API uses one token sent in the `X-CSRF-Token` header, rather than the
per-form hidden field of the Twig UI: a JSON client has no rendered form to read
a token from. The token is issued by the **read** endpoint and verified on
**every write** endpoint.

#### Which route does what

| Route | CSRF |
|-------|------|
| `GET {prefix}/api/events` | **Issues** the token, under `csrfToken`. Never verifies one — a `GET` changes nothing |
| `POST {prefix}/api/events` | **Verifies** the `X-CSRF-Token` header |
| `PATCH`, `PUT {prefix}/api/events/{id}` | **Verifies** |
| `DELETE {prefix}/api/events/{id}` | **Verifies** |
| `POST {prefix}/api/events/{id}/exclusions` | **Verifies** |
| `DELETE {prefix}/api/events/{id}/exclusions/{date}` | **Verifies** |

The token is a standard Symfony CSRF token under the id `calendar_api`. It is
tied to the session, so it stays valid for as long as the session that fetched
it: a client fetches the calendar once, keeps the token, and reuses it on every
subsequent write.

#### The full round-trip

```js
// 1. Read the calendar. The response carries the token.
const calendar = await (await fetch('/events/api/events?view=month&date=2025-01-15', {
    credentials: 'include',
})).json();

const csrfToken = calendar.csrfToken;   // "a3f1c9e2b7d4" — absent if csrf is off

// 2. Send it back on any write.
const created = await fetch('/events/api/events', {
    method: 'POST',
    credentials: 'include',
    headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken,
    },
    body: JSON.stringify({ title: 'Réunion', startDate: '2025-01-15T10:00:00+01:00' }),
});
// created.status === 201
```

Omit the header, or send a stale one, and the write answers `403`:

```json
{"error": "Invalid or missing \"X-CSRF-Token\" header."}
```

#### Order of the checks

Authorization runs **before** CSRF on every write endpoint. A user the voter
denies therefore gets a `403` from the voter whether or not a token was sent —
CSRF is the second gate, not the first, and it never turns a denial into an
acceptance.

#### Turning it off

CSRF matters only when a **session cookie** is what authenticates the request.
An application whose API sits behind a stateless firewall (a bearer token in
`Authorization`) is not exposed to CSRF and should turn it off:

```yaml
calendar:
    api:
        csrf: false
```

Disabled, the verification always passes and the read endpoint stops emitting
the `csrfToken` key altogether — its absence is the signal, so a client can
branch on it rather than being configured twice.

Left *enabled* without a CSRF token manager available, the bundle raises a
`LogicException` at construction rather than pretending to protect the
endpoints. Enable one with `framework.csrf_protection: true` (which needs
`symfony/security-csrf`), or set `calendar.api.csrf` to `false`.

> The Twig UI is unaffected: it keeps its per-form hidden field. The API path
> submits the same `EventType` with the form's own CSRF check disabled, because
> it has already validated the header instead — one token contract per client
> type, never two on the same request.

### Cross-origin front-ends

The bundle sets no CORS header: doing so would fight with whatever your
application already uses. If your front-end is served from another origin (a
Vite dev server, say), configure it in your application, for example with
`nelmio/cors-bundle`:

```yaml
nelmio_cors:
    paths:
        '^/events/api':
            allow_origin: ['http://localhost:5173']
            allow_headers: ['Content-Type', 'X-CSRF-Token']
            allow_methods: ['GET', 'POST', 'PATCH', 'PUT', 'DELETE']
            allow_credentials: true
```

With cookie-based authentication, `allow_credentials: true` on the server and
`credentials: 'include'` on the client are both required, and your session
cookie needs `SameSite=None; Secure` to survive a cross-site request.

## Security

By default the calendar performs **no authorization**: any request carrying a
valid CSRF token may create, edit or delete any event. This is the historical
behaviour, kept as the default so upgrading the bundle does not lock existing
applications out of their own calendar.

Enable the checks explicitly:

```yaml
# config/packages/calendar.yaml
calendar:
    security:
        enabled: true          # requires symfony/security-bundle
        admin_role: ROLE_ADMIN # bypasses every check, including ownership; null to disable
        owner_only: true       # restrict edit/delete to the event owner
        roles:                 # role required per action, null for none
            view: ~
            create: ROLE_USER
            edit: ROLE_USER
            delete: ROLE_CALENDAR_MANAGER
```

Once enabled, an unauthenticated user is denied every action, and the
`CALENDAR_EVENT_VIEW`, `CALENDAR_EVENT_CREATE`, `CALENDAR_EVENT_EDIT` and
`CALENDAR_EVENT_DELETE` attributes are enforced by the bundle's controllers and
by the JSON API. You can use them in your own code too:

```twig
{% if is_granted('CALENDAR_EVENT_EDIT', event) %}
    <a href="{{ path('calendar_event_edit', {id: event.id}) }}">Edit</a>
{% endif %}
```

Enabling `calendar.security` without SecurityBundle installed raises an
exception at compile time, rather than silently granting everything.

### Per-owner restriction

With `owner_only: true`, an entity implementing `CalendarEventOwnerInterface`
is only editable and deletable by its owner:

```php
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventOwnerInterface;
use JeanSebastienChristophe\CalendarBundle\Trait\CalendarEventTrait;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
class Event implements CalendarEventInterface, CalendarEventOwnerInterface
{
    use CalendarEventTrait;

    // Set it when the event is created, for example in a Doctrine prePersist
    // listener reading Security::getUser(): the bundle cannot know your User.
    #[ORM\ManyToOne(targetEntity: User::class)]
    private ?User $owner = null;

    public function getOwner(): ?UserInterface
    {
        return $this->owner;
    }
}
```

Ownership gates **writing only**: a calendar stays readable by everyone who
passes the `view` role, which is what a shared team calendar needs. An event
whose owner is `null` is editable by nobody (except `admin_role`). Entities that
do not implement the interface are treated as shared and only subject to the
role requirements.

### Per-user calendars

If each user should only *see* their own events, turn the calendar private:

```yaml
calendar:
    security:
        enabled: true
        private: true
```

`VIEW` then becomes owner-gated as well, and every model — the Twig views, the
JSON API, anything built on `CalendarViewBuilder` — is filtered through the
voter, so events the user may not view never reach the response. Setting
`private` without `enabled` raises an exception rather than filtering nothing.

So do the two configurations that could not tell users apart: an `event_class`
that does not implement `CalendarEventOwnerInterface` (the bundled `Event` does
not), and `owner_only: false`. **Versions 1.1.0 to 1.2.1 accepted both, and
showed every event to every authenticated user.**

To filter on something other than ownership (a team, a tenant), implement
`CalendarEventFilterInterface` and alias it:

```yaml
services:
    JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventFilterInterface:
        alias: App\Calendar\TeamEventFilter
```

**Known limitation.** The EasyAdmin dashboard widget computes its statistics as
SQL aggregates, which cannot go through the filter: under `private` the listed
events are filtered but the totals still count every event. Scope them in your
own repository (`calendar.event_class`) if the numbers themselves are sensitive.

### Authorization in EasyAdmin

Enabling `calendar.security` also applies the calendar attributes to the bundled
`EventCrudController` (per-action permissions plus a per-entity `VIEW` check)
and guards `CalendarDashboardWidget`, which reads the repository directly. Both
stay permissive while `calendar.security` is disabled, since the attributes
would otherwise match no voter and be denied.

## Dark mode, drag and drop, real time

```yaml
# config/packages/calendar.yaml
calendar:
    color_scheme: auto     # light (default), dark, or auto
    drag_and_drop: true    # default: false
    realtime: true         # default: false
```

### Color scheme

`auto` follows the preference of the visitor's system. The scheme applies to the
standalone page, the calendar and its forms, and sets Bootstrap's
`data-bs-theme` on them. When you embed the calendar in your own layout, the rest
of your page keeps its own colors.

To change the dark colors, redefine the variables in a stylesheet loaded after
the calendar's:

```css
[data-calendar-color-scheme="dark"][data-calendar-color-scheme] {
    --calendar-bg: #101418;
    --calendar-border: #2a3138;
}
```

The EasyAdmin widgets are not concerned: they follow EasyAdmin.

### Drag and drop

Events move to another day, and to another hour in the week and day views. They
keep their duration and their excluded dates move along. Users only get to drag
what `calendar.security` lets them edit, and external events stay where they
are. This relies on the browser's native drag and drop, which most touch screens
do not support; the form remains available there.

### Real time

```bash
composer require symfony/mercure-bundle symfony/ux-turbo:^3.1
```

Every open calendar refreshes as soon as an event is created, changed or
deleted through Doctrine, wherever it comes from: the calendar, the JSON API,
EasyAdmin or your own code. Bulk DQL and SQL queries bypass Doctrine's events and
are not seen.

The bundle publishes only a "something changed" signal. Each browser then loads
its own view, so roles and private calendars keep applying. An unreachable hub is
logged and never prevents an event from being saved.

```yaml
calendar:
    realtime:
        topic: my-app-calendar   # default: ux-calendar; change it on a shared hub
        private: true            # default: the value of calendar.security.enabled
```

A private topic requires the hub and the application to share a domain, because
the subscription is authorized by a cookie. UX Turbo's Mercure element must be
imported by your `assets/controllers.json`, as its Flex recipe does:

```json
"@symfony/ux-turbo": {
    "turbo-core": {
        "enabled": true,
        "fetch": "eager",
        "autoimport": { "@symfony/ux-turbo/dist/mercure_stream_source_element.js": true }
    }
}
```

## Google Calendar, Apple Calendar, Outlook

The bundle exchanges events in the iCalendar format, which all of them speak.
There is no Google API project or OAuth consent screen to set up; in return,
each direction is **read-only** for the other side.

```bash
composer require sabre/vobject symfony/http-client
```

### Showing an external calendar

```yaml
# config/packages/calendar.yaml
calendar:
    ical:
        sources:
            google:
                url: '%env(GOOGLE_CALENDAR_ICAL_URL)%'
                color: '#0b8043'
            holidays:
                url: 'https://calendar.google.com/calendar/ical/fr.french%%23holiday%%40group.v.calendar.google.com/public/basic.ics'
        cache_ttl: 900   # seconds
        timeout: 5       # seconds, before showing the page without it
```

In Google Calendar, the URL is under *Settings → your calendar → Integrate
calendar → Secret address in iCal format*. Note that `%` must be doubled when a
URL is written directly in YAML, but not in an environment variable.

The events, recurring ones included, appear in every view and in the JSON API,
where they carry `"readOnly": true`, a `source`, and a string `id`. A source
that fails is skipped and logged, never an error page.

> **Warning.** Everyone who can see your calendar sees these events, with their
> titles and, through the JSON API, their descriptions. If `calendar.security`
> is disabled, that means everyone. Think twice before plugging a personal
> calendar into a public page, and never build a source URL from user input.

The EasyAdmin widget and CRUD only know the events of your own database. If you
override `_event.html.twig`, handle events without an id: test
`event.externalReference is defined`, as the bundled template does.

### Subscribing to your calendar

Import the route and set a token:

```yaml
# config/routes.yaml
calendar_bundle_ical:
    resource: '@CalendarBundle/config/routes/ical.yaml'
```

```yaml
# config/packages/calendar.yaml
calendar:
    ical:
        feed:
            token: '%env(CALENDAR_ICAL_TOKEN)%'
            name: 'Team calendar'
            past_days: 90
            future_days: 365
```

```bash
php -r "echo bin2hex(random_bytes(32));"   # at least 32 characters are required
```

The feed is then at `https://example.org{prefix}/feed/{token}.ics`. In Google
Calendar, add it with *Other calendars → From URL*; the URL must be reachable
from the internet, and Google refreshes at its own pace, commonly several hours.

> **Warning.** The token is the only protection: calendar services send no
> credentials, so whoever holds the URL reads every event, whatever
> `calendar.security` says. It also ends up in your web server's access logs.
> Change the token to revoke access.

If a firewall rule covers the calendar, let the feed through before it:

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/events/feed/, roles: PUBLIC_ACCESS }
        - { path: ^/events, roles: ROLE_USER }
```

Both directions are refused under `calendar.security.private`, which they could
not honour. External events are not republished in the feed.

## Custom entity

The default entity is `JeanSebastienChristophe\CalendarBundle\Entity\Event`. To use your own entity, it must implement `CalendarEventInterface`. The `CalendarEventTrait` provides the common Doctrine mapping.

You can configure the entity with the install command:

```bash
php bin/console ux-calendar:install --event-class='App\Entity\MyEvent'
```

```php
<?php

namespace App\Entity;

use App\Repository\MyEventRepository;
use Doctrine\ORM\Mapping as ORM;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Trait\CalendarEventTrait;

#[ORM\Entity(repositoryClass: MyEventRepository::class)]
#[ORM\HasLifecycleCallbacks]
class MyEvent implements CalendarEventInterface
{
    use CalendarEventTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
```

The associated repository must implement `CalendarEventRepositoryInterface`, because the bundle's controller loads the monthly events through `findByMonth()`.

```php
<?php

namespace App\Repository;

use App\Entity\MyEvent;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventRepositoryInterface;

/**
 * @extends ServiceEntityRepository<MyEvent>
 */
final class MyEventRepository extends ServiceEntityRepository implements CalendarEventRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MyEvent::class);
    }

    public function findByMonth(int $year, int $month): array
    {
        $start = new \DateTime(sprintf('%d-%02d-01 00:00:00', $year, $month));
        $end = (clone $start)->modify('last day of this month')->setTime(23, 59, 59);

        return $this->createQueryBuilder('e')
            ->where('e.startDate BETWEEN :start AND :end')
            ->orWhere('e.endDate BETWEEN :start AND :end')
            ->orWhere('e.startDate <= :start AND e.endDate >= :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('e.startDate', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
```

### Week and day views (optional interface)

The week and day views work out of the box: the controller falls back to `findByMonth()` for the months covered. For a single query optimized over an arbitrary range, also implement `CalendarEventRangeRepositoryInterface`:

```php
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventRangeRepositoryInterface;
use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventRepositoryInterface;

final class MyEventRepository extends ServiceEntityRepository implements
    CalendarEventRepositoryInterface,
    CalendarEventRangeRepositoryInterface
{
    // ... findByMonth() ...

    public function findByDateRange(\DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.startDate BETWEEN :start AND :end')
            ->orWhere('e.endDate BETWEEN :start AND :end')
            ->orWhere('e.startDate <= :start AND e.endDate >= :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('e.startDate', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
```

Then configure the bundle:

```yaml
calendar:
    event_class: App\Entity\MyEvent
```

This value is used by the controllers, the argument resolver, `EventType` and `EventCrudController`. A `createForm(EventType::class, $event)` call therefore expects the configured entity, not the bundle's default entity.

As soon as `event_class` points somewhere else, the bundle stops registering the Doctrine mapping for its own `Event` entity: your schema only contains your table, with no leftover `calendar_events`. Mapping your entity is then up to your application, as usual.

## EasyAdmin

The EasyAdmin helpers are optional. Install EasyAdmin if needed:

```bash
composer require easycorp/easyadmin-bundle
```

Then reference the provided CRUD in your dashboard:

```php
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use JeanSebastienChristophe\CalendarBundle\Admin\EventCrudController;
use JeanSebastienChristophe\CalendarBundle\Entity\Event;

yield MenuItem::linkToCrud('Events', 'fa fa-calendar', Event::class)
    ->setController(EventCrudController::class);
```

`EventCrudController::getEntityFqcn()` follows `calendar.event_class`, so with a custom entity link the menu item to that class instead:

```php
yield MenuItem::linkToCrud('Events', 'fa fa-calendar', MyEvent::class)
    ->setController(EventCrudController::class);
```

See also:

- [EasyAdmin guide](docs/EASYADMIN.md)
- [Advanced EasyAdmin guide](docs/EASYADMIN_INTEGRATION.md)
- [Advanced usage guide](docs/USAGE.md)
- [SQL migration](docs/MIGRATION.md)

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Quality

The repository does not version `vendor/`. Install the dependencies with Composer:

```bash
composer install
```

Useful commands before a PR or a tag:

```bash
composer validate --strict
composer audit
composer analyse
composer test
```

`composer analyse` runs PHPStan at level 5 with the Symfony and Doctrine extensions.

## Roadmap

- Dark mode and design presets stacked over the current themes
- Drag and drop to move events
- Full recurring events (`excludedDates` currently excludes occurrences of a recurrence the bundle does not implement yet)
- Event categories

## Contributing

1. Fork the project
2. Create a branch (`git checkout -b feature/amazing-feature`)
3. Install the dependencies (`composer install`)
4. Run `composer analyse` and `composer test`
5. Push the branch and open a Pull Request

## License

MIT

## Support

For any question or issue, open an issue on GitHub: <https://github.com/JsD3v/ux-calendar-bundle/issues>
