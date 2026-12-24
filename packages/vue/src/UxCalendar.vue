<script setup lang="ts">
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { CalendarApiError } from './bundleAdapter';
import { addDays, dayOf, daysBetween, daysOf, format, isDay, move, shift, timeOf, today } from './dates';
import EventDialog from './EventDialog.vue';
import { compare, hourOn, occursOn } from './events';
import { messages as englishMessages, type Messages } from './messages';
import type { CalendarAdapter, CalendarEvent, CalendarEventInput, CalendarView, DayString, Violation } from './types';

const {
    adapter,
    views = ['month', 'week', 'day'],
    colorScheme = 'light',
    draggable = true,
    dialog = true,
    locale,
    timeZone,
    messages = {},
} = defineProps<{
    adapter: CalendarAdapter;
    views?: CalendarView[];
    /** `auto` follows the preference of the visitor. */
    colorScheme?: 'light' | 'dark' | 'auto';
    draggable?: boolean;
    /** Set to false to open your own form from `event-click` and `slot-click`. */
    dialog?: boolean;
    locale?: string;
    /** Decides which day is today; defaults to the visitor's timezone. */
    timeZone?: string;
    messages?: Partial<Messages>;
}>();

const emit = defineEmits<{
    'event-click': [event: CalendarEvent];
    'slot-click': [start: string, allDay: boolean];
    change: [];
    error: [error: unknown];
}>();

defineSlots<{ event?(props: { event: CalendarEvent; day: DayString }): unknown }>();

const view = defineModel<CalendarView>('view', { default: 'month' });
const date = defineModel<DayString>('date', { default: () => today() });

const events = shallowRef<CalendarEvent[]>([]);
const loading = ref(false);
const failure = ref<string | null>(null);
const editing = shallowRef<{ event: CalendarEvent | null; initial: CalendarEventInput } | null>(null);
const saving = ref(false);
const dialogError = ref<string | null>(null);
const violations = shallowRef<Violation[]>([]);

const text = computed<Messages>(() => ({ ...englishMessages, ...messages }));
const currentDate = computed(() => (isDay(date.value) ? date.value : today(timeZone)));
const currentView = computed(() => (views.includes(view.value) ? view.value : views[0] ?? 'month'));
const days = computed(() => daysOf(currentView.value, currentDate.value));
const now = computed(() => today(timeZone));
const eventsByDay = computed(() => new Map(
    days.value.map((day) => [day, events.value.filter((event) => occursOn(event, day)).sort(compare)]),
));
const heading = computed(() => {
    if (currentView.value === 'month') return format(currentDate.value, locale, { month: 'long', year: 'numeric' });
    if (currentView.value === 'day') return format(currentDate.value, locale, { dateStyle: 'full' });

    return `${format(days.value[0]!, locale, { dateStyle: 'medium' })} – ${format(days.value[6]!, locale, { dateStyle: 'medium' })}`;
});

let request: AbortController | undefined;

async function reload(): Promise<void> {
    // Only the last request counts: a slow answer for the previous month must
    // not replace the month now displayed.
    request?.abort();
    const current = request = new AbortController();
    loading.value = true;

    try {
        const loaded = await adapter.load(currentView.value, currentDate.value, current.signal);
        if (current !== request) return;
        events.value = loaded;
        failure.value = null;
    } catch (error) {
        if (current !== request) return;
        fail(error);
    } finally {
        if (current === request) loading.value = false;
    }
}

function fail(error: unknown): void {
    failure.value = text.value.error;
    emit('error', error);
}

watch([() => adapter, currentView, currentDate], reload, { immediate: true });
onBeforeUnmount(() => { request?.abort(); request = undefined; });
defineExpose({ reload });

const inHour = (day: DayString, hour: number) =>
    eventsByDay.value.get(day)!.filter((event) => !event.allDay && hourOn(event, day) === hour);
const allDayOn = (day: DayString) => eventsByDay.value.get(day)!.filter((event) => event.allDay);
const at = (day: DayString, hour: number) => `${day}T${String(hour).padStart(2, '0')}:00`;

function openSlot(day: DayString, hour?: number, allDay = false): void {
    const start = at(day, hour ?? 9);
    emit('slot-click', start, allDay);
    if (!dialog || !adapter.create) return;

    open(null, {
        title: '', start, end: shift(start, 0, 1), allDay, description: null, color: '#3788d8',
    });
}

function openEvent(event: CalendarEvent): void {
    emit('event-click', event);
    if (!dialog || event.readOnly) return;

    const { title, start, end, allDay, description, color } = event;
    open(event, { title, start, end, allDay, description, color });
}

function open(event: CalendarEvent | null, initial: CalendarEventInput): void {
    dialogError.value = null;
    violations.value = [];
    editing.value = { event, initial };
}

async function commit(action: () => Promise<unknown> | undefined): Promise<void> {
    if (saving.value) return;
    saving.value = true;
    dialogError.value = null;
    violations.value = [];

    try {
        await action();
        editing.value = null;
        emit('change');
        await reload();
    } catch (error) {
        violations.value = error instanceof CalendarApiError ? error.violations : [];
        dialogError.value = violations.value.length ? null : text.value.error;
        emit('error', error);
    } finally {
        saving.value = false;
    }
}

const save = (input: CalendarEventInput) => commit(() => {
    const event = editing.value?.event;

    return event ? adapter.update?.(event.id, input) : adapter.create?.(input);
});
const remove = () => commit(() => adapter.remove?.(editing.value!.event!.id));

/* Drag and drop */

const dragged = shallowRef<{ event: CalendarEvent; day: DayString; hour?: number } | null>(null);
const dropTarget = ref<string | null>(null);
const canDrag = (event: CalendarEvent) => draggable && !event.readOnly && adapter.update !== undefined;

function dragStart(native: DragEvent, event: CalendarEvent, day: DayString, hour?: number): void {
    dragged.value = { event, day, hour };
    // Firefox does not start a drag without data.
    native.dataTransfer?.setData('text/plain', event.title);
}

function dragOver(native: DragEvent, key: string): void {
    if (!dragged.value) return;
    native.preventDefault();
    dropTarget.value = key;
}

function dragEnd(): void {
    dragged.value = null;
    dropTarget.value = null;
}

async function drop(day: DayString, hour?: number): Promise<void> {
    const source = dragged.value;
    dragEnd();
    if (!source) return;

    const { event } = source;
    const offset = daysBetween(source.day, day);
    // The hour only means something on the first day of a timed event.
    const hours = hour !== undefined && source.hour !== undefined && dayOf(event.start) === source.day ? hour - source.hour : 0;
    if (offset === 0 && hours === 0) return;

    const changes = { start: shift(event.start, offset, hours), end: shift(event.end, offset, hours) };

    // Show it in place at once; reload() brings back the truth either way.
    events.value = events.value.map((candidate) => (candidate === event
        ? { ...event, ...changes, excludedDates: event.excludedDates?.map((excluded) => addDays(excluded, offset)) }
        : candidate));

    try {
        await adapter.update?.(event.id, changes);
        emit('change');
        await reload();
    } catch (error) {
        await reload();
        fail(error);
    }
}
</script>

<template>
    <section class="uxc" :data-color-scheme="colorScheme" :aria-busy="loading">
        <header class="uxc-toolbar">
            <div class="uxc-group">
                <button type="button" :aria-label="text.previous" @click="date = move(currentView, currentDate, -1)">‹</button>
                <button type="button" @click="date = now">{{ text.today }}</button>
                <button type="button" :aria-label="text.next" @click="date = move(currentView, currentDate, 1)">›</button>
            </div>
            <h2 aria-live="polite">{{ heading }}</h2>
            <div v-if="views.length > 1" class="uxc-group">
                <button v-for="name in views" :key="name" type="button" :aria-pressed="name === currentView" @click="view = name">{{ text[name] }}</button>
            </div>
            <button v-if="dialog && adapter.create" type="button" class="uxc-primary" @click="openSlot(currentDate)">{{ text.newEvent }}</button>
        </header>

        <p v-if="failure" class="uxc-errors" role="alert">{{ failure }}</p>

        <div v-if="currentView === 'month'" class="uxc-month">
            <div v-for="day in days.slice(0, 7)" :key="day" class="uxc-weekday">{{ format(day, locale, { weekday: 'short' }) }}</div>
            <template v-for="day in days" :key="day">
            <!-- Only the events of the month are loaded: showing its neighbours would show them empty. -->
            <div v-if="day.slice(0, 7) !== currentDate.slice(0, 7)" class="uxc-cell uxc-outside" />
            <div
                v-else class="uxc-cell" :data-date="day"
                :class="{ 'uxc-today': day === now, 'uxc-drop': dropTarget === day }"
                @dragover="dragOver($event, day)" @drop.prevent="drop(day)"
            >
                <button type="button" class="uxc-daynumber" :aria-label="format(day, locale, { dateStyle: 'full' })" @click="openSlot(day)">{{ Number(day.slice(8)) }}</button>
                <button
                    v-for="event in eventsByDay.get(day)" :key="event.id" type="button" class="uxc-event"
                    :style="{ '--uxc-event': event.color ?? undefined }" :draggable="canDrag(event)" :data-event-id="event.id"
                    @click="openEvent(event)" @dragstart="dragStart($event, event, day)" @dragend="dragEnd"
                >
                    <slot name="event" :event="event" :day="day"><time v-if="!event.allDay && dayOf(event.start) === day">{{ timeOf(event.start) }}</time> {{ event.title }}</slot>
                </button>
            </div>
            </template>
        </div>

        <div v-else class="uxc-time" :style="{ '--uxc-columns': days.length }">
            <div class="uxc-axis" />
            <div v-for="day in days" :key="day" class="uxc-weekday" :class="{ 'uxc-today': day === now }">{{ format(day, locale, { weekday: 'short', day: 'numeric' }) }}</div>

            <div class="uxc-axis">{{ text.allDay }}</div>
            <div
                v-for="day in days" :key="`all-${day}`" class="uxc-slot" :data-date="day" :class="{ 'uxc-drop': dropTarget === `all-${day}` }"
                @click.self="openSlot(day, undefined, true)" @dragover="dragOver($event, `all-${day}`)" @drop.prevent="drop(day)"
            >
                <button
                    v-for="event in allDayOn(day)" :key="event.id" type="button" class="uxc-event"
                    :style="{ '--uxc-event': event.color ?? undefined }" :draggable="canDrag(event)" :data-event-id="event.id"
                    @click="openEvent(event)" @dragstart="dragStart($event, event, day)" @dragend="dragEnd"
                >
                    <slot name="event" :event="event" :day="day">{{ event.title }}</slot>
                </button>
            </div>

            <template v-for="(_, hour) in 24" :key="hour">
                <div class="uxc-axis">{{ timeOf(at(currentDate, hour)) }}</div>
                <div
                    v-for="day in days" :key="`${day}-${hour}`" class="uxc-slot" :data-date="day" :data-hour="hour"
                    :class="{ 'uxc-today': day === now, 'uxc-drop': dropTarget === `${day}-${hour}` }"
                    @click.self="openSlot(day, hour)" @dragover="dragOver($event, `${day}-${hour}`)" @drop.prevent="drop(day, hour)"
                >
                    <button
                        v-for="event in inHour(day, hour)" :key="event.id" type="button" class="uxc-event"
                        :style="{ '--uxc-event': event.color ?? undefined }" :draggable="canDrag(event)" :data-event-id="event.id"
                        @click="openEvent(event)" @dragstart="dragStart($event, event, day, hour)" @dragend="dragEnd"
                    >
                        <slot name="event" :event="event" :day="day"><time>{{ timeOf(event.start) }}</time> {{ event.title }}</slot>
                    </button>
                </div>
            </template>
        </div>

        <EventDialog
            v-if="editing" :initial="editing.initial" :is-new="editing.event === null" :busy="saving" :error="dialogError" :violations="violations" :messages="text"
            :can-save="editing.event ? adapter.update !== undefined : adapter.create !== undefined"
            :can-delete="editing.event !== null && adapter.remove !== undefined"
            @save="save" @delete="remove" @close="editing = null"
        />
    </section>
</template>

<style>
.uxc {
    --uxc-bg: #fff; --uxc-bg-alt: #f8f9fa; --uxc-text: #212529; --uxc-muted: #6c757d;
    --uxc-line: #dee2e6; --uxc-primary: #0d6efd; --uxc-danger: #b02a37; --uxc-today: #e7f3ff; --uxc-radius: 6px;
    color-scheme: light; color: var(--uxc-text); background: var(--uxc-bg); font-family: inherit;
}
.uxc[data-color-scheme="dark"] {
    --uxc-bg: #212529; --uxc-bg-alt: #2b3035; --uxc-text: #dee2e6; --uxc-muted: #adb5bd; --uxc-line: #495057; --uxc-danger: #ea868f; --uxc-today: #1c3350;
    color-scheme: dark;
}
@media (prefers-color-scheme: dark) {
    .uxc[data-color-scheme="auto"] {
        --uxc-bg: #212529; --uxc-bg-alt: #2b3035; --uxc-text: #dee2e6; --uxc-muted: #adb5bd; --uxc-line: #495057; --uxc-danger: #ea868f; --uxc-today: #1c3350;
        color-scheme: dark;
    }
}
.uxc *, .uxc *::before { box-sizing: border-box; }
.uxc button { font: inherit; color: inherit; background: var(--uxc-bg); border: 1px solid var(--uxc-line); border-radius: var(--uxc-radius); padding: .35em .75em; cursor: pointer; }
.uxc button:disabled { opacity: .6; cursor: default; }
.uxc button[aria-pressed="true"], .uxc button.uxc-primary { background: var(--uxc-primary); border-color: var(--uxc-primary); color: #fff; }
.uxc button.uxc-danger { color: var(--uxc-danger); border-color: currentColor; }
.uxc-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-bottom: .75rem; }
.uxc-toolbar h2 { flex: 1; margin: 0; font-size: 1.25rem; text-align: center; }
.uxc-toolbar h2::first-letter { text-transform: uppercase; }
.uxc-group { display: flex; gap: 2px; }
.uxc-month, .uxc-time { display: grid; border: 1px solid var(--uxc-line); border-width: 1px 0 0 1px; }
.uxc-month { grid-template-columns: repeat(7, minmax(0, 1fr)); }
.uxc-time { grid-template-columns: 4.5rem repeat(var(--uxc-columns), minmax(0, 1fr)); }
.uxc-weekday, .uxc-axis, .uxc-cell, .uxc-slot { border: 1px solid var(--uxc-line); border-width: 0 1px 1px 0; padding: 4px; min-width: 0; }
.uxc-weekday { background: var(--uxc-bg-alt); text-align: center; font-weight: 600; }
.uxc-axis { color: var(--uxc-muted); font-size: .75rem; text-align: right; }
.uxc-cell { min-height: 6.5rem; }
.uxc-slot { min-height: 2.5rem; cursor: pointer; }
.uxc-outside { background: var(--uxc-bg-alt); }
.uxc-today { background: var(--uxc-today); }
.uxc-drop { outline: 2px dashed var(--uxc-primary); outline-offset: -2px; }
.uxc button.uxc-daynumber { border: 0; background: none; padding: 0 .4em; }
.uxc button.uxc-event { display: block; width: 100%; margin-top: 2px; padding: 2px 6px; border: 0; border-left: 4px solid var(--uxc-event, #3788d8); border-radius: 3px; background: color-mix(in srgb, var(--uxc-event, #3788d8) 22%, var(--uxc-bg)); font-size: .8125rem; text-align: left; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.uxc button.uxc-event[draggable="true"] { cursor: grab; }
.uxc-errors { color: var(--uxc-danger); margin: .5rem 0; padding: 0; list-style: none; }
.uxc-backdrop { position: fixed; inset: 0; z-index: 1050; display: grid; place-items: center; padding: 1rem; background: rgb(0 0 0 / .5); }
.uxc-dialog { width: min(32rem, 100%); max-height: 100%; overflow: auto; padding: 1.25rem; border-radius: var(--uxc-radius); background: var(--uxc-bg); }
.uxc-dialog h3 { margin: 0 0 .75rem; }
.uxc-dialog fieldset { border: 0; margin: 0; padding: 0; min-width: 0; }
.uxc-dialog label { display: block; flex: 1; margin-bottom: .75rem; }
.uxc-dialog input:not([type="checkbox"], [type="color"]), .uxc-dialog textarea { display: block; width: 100%; padding: .4em .6em; font: inherit; color: inherit; background: var(--uxc-bg); border: 1px solid var(--uxc-line); border-radius: var(--uxc-radius); }
.uxc-row, .uxc-actions { display: flex; flex-wrap: wrap; gap: .75rem; }
.uxc-spacer { flex: 1; }
@media (max-width: 640px) { .uxc-cell { min-height: 4rem; } .uxc-time { grid-template-columns: 3rem repeat(var(--uxc-columns), minmax(0, 1fr)); } }
</style>
