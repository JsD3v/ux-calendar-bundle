# ux-calendar-vue

A Vue 3 calendar with month, week and day views, drag and drop, dark mode and an
event form. It talks to the JSON API of
[ux-calendar-bundle](https://github.com/JsD3v/ux-calendar-bundle), or to any back
end through a small adapter. Vue is its only dependency.

## Usage

```bash
npm install @jean-sebastien-christophe/ux-calendar-vue
```

```vue
<script setup>
import { UxCalendar, createBundleAdapter, frenchMessages } from '@jean-sebastien-christophe/ux-calendar-vue';
import '@jean-sebastien-christophe/ux-calendar-vue/style.css';

const adapter = createBundleAdapter({ baseUrl: '/events' });
</script>

<template>
    <UxCalendar :adapter="adapter" locale="fr" :messages="frenchMessages" color-scheme="auto" />
</template>
```

Create the adapter once, outside the template: a new adapter reloads the events.

### On the Symfony side

Import `@CalendarBundle/config/routes/api.yaml` and read the bundle's
[Security](https://github.com/JsD3v/ux-calendar-bundle#security) section: without
`calendar.security`, anyone who can reach the API can read and change events.

`createBundleAdapter()` takes `baseUrl` (your `route_prefix`), `headers` (an
object, or a function for a token that changes), `credentials` and `fetch`. It
sends the session cookie and handles the CSRF token.

## Props

| Prop | Default | |
|------|---------|---|
| `adapter` | required | Where events come from |
| `v-model:view` | `'month'` | `month`, `week` or `day` |
| `v-model:date` | today | `YYYY-MM-DD` |
| `views` | all three | Views offered |
| `color-scheme` | `'light'` | `light`, `dark` or `auto` |
| `draggable` | `true` | Needs `adapter.update` |
| `dialog` | `true` | `false` to provide your own form |
| `locale` | the browser's | For dates |
| `time-zone` | the visitor's | Decides which day is today |
| `messages` | English | Partial override; `frenchMessages` is included |

Events: `event-click`, `slot-click` (start, all day), `change`, `error`. The
`event` slot receives `{ event, day }`. `reload()` is exposed on the component.
Colors are the `--uxc-*` CSS variables on `.uxc`.

## Another back end

```ts
import type { CalendarAdapter } from '@jean-sebastien-christophe/ux-calendar-vue';

const adapter: CalendarAdapter = {
    load: (view, date, signal) => fetch(`/my-api?view=${view}&date=${date}`, { signal }).then((r) => r.json()),
    update: (id, changes) => save(id, changes),
    // Without create and remove, the component does not offer them.
};
```

Times are wall-clock strings without an offset, such as `2025-01-15T10:00`: an
event at 10:00 shows at 10:00 wherever the visitor is.

## Limits

- Drag and drop uses the browser's native API, which most touch screens do not
  support.
- No live refresh yet: call `reload()` when your application learns of a change.

## Development

`npm ci`, then `npm run typecheck`, `npm test`, `npm run build`.
