import { toLocalDateTime } from './dates';
import type { CalendarAdapter, CalendarEvent, CalendarEventInput, DayString, Violation } from './types';

export interface BundleAdapterOptions {
    /** `calendar.route_prefix`, with the origin if it is another one. */
    baseUrl?: string;
    /** Sent with every request, for example an `Authorization` header. */
    headers?: Record<string, string> | (() => Record<string, string>);
    /** Defaults to `include`, so the session cookie also works across origins. */
    credentials?: RequestCredentials;
    fetch?: typeof globalThis.fetch;
}

/** An event as sent by `GET {prefix}/api/events`. */
export interface BundleEvent {
    id: string | number;
    title: string | null;
    description: string | null;
    start: string;
    end: string;
    allDay: boolean;
    color: string | null;
    readOnly?: boolean;
    source?: string;
}

interface Placement {
    date: DayString;
    events?: Array<string | number>;
    allDay?: Array<string | number>;
    hours?: Array<Array<string | number>>;
}

export interface BundleResponse {
    events: BundleEvent[];
    csrfToken?: string;
    timezone: string;
    weeks?: Array<Array<Placement | null>>;
    days?: Placement[];
}

export class CalendarApiError extends Error {
    constructor(
        message: string,
        readonly status: number,
        readonly violations: Violation[] = [],
    ) {
        super(message);
        this.name = 'CalendarApiError';
    }
}

/**
 * Talks to the JSON API of ux-calendar-bundle, CSRF token included.
 */
export function createBundleAdapter(options: BundleAdapterOptions = {}): Required<CalendarAdapter> {
    const endpoint = `${(options.baseUrl ?? '/events').replace(/\/+$/, '')}/api/events`;
    const request = options.fetch ?? ((...args: Parameters<typeof fetch>) => globalThis.fetch(...args));
    let csrfToken: string | undefined;

    async function send(url: string, init: RequestInit = {}): Promise<unknown> {
        const headers = typeof options.headers === 'function' ? options.headers() : options.headers;
        const response = await request(url, {
            ...init,
            credentials: options.credentials ?? 'include',
            headers: {
                Accept: 'application/json',
                ...(init.body === undefined ? {} : { 'Content-Type': 'application/json' }),
                ...(init.method !== undefined && csrfToken !== undefined ? { 'X-CSRF-Token': csrfToken } : {}),
                ...headers,
            },
        });

        // A redirect to a login page, or a proxy error, is not JSON.
        const text = await response.text();
        let body: { error?: string; violations?: Violation[] } | null = null;
        try {
            body = text === '' ? null : JSON.parse(text);
        } catch {
            throw new CalendarApiError('The calendar API did not answer with JSON.', response.status);
        }

        if (!response.ok) {
            throw new CalendarApiError(body?.error ?? `HTTP ${response.status}`, response.status, body?.violations ?? []);
        }

        return body;
    }

    const url = (id: string | number) => `${endpoint}/${encodeURIComponent(id)}`;

    return {
        async load(view, date, signal) {
            const response = await send(`${endpoint}?${new URLSearchParams({ view, date })}`, { signal }) as BundleResponse;
            csrfToken = response.csrfToken;

            return response.events.map((event) => fromBundle(event, response));
        },
        create: (event) => send(endpoint, { method: 'POST', body: JSON.stringify(toBundle(event)) }),
        update: (id, changes) => send(url(id), { method: 'PATCH', body: JSON.stringify(toBundle(changes)) }),
        remove: (id) => send(url(id), { method: 'DELETE' }),
    };
}

/**
 * The API does not list the excluded dates of an event, but it leaves the event
 * out of those days: read them back from the grid it sends.
 */
function fromBundle(event: BundleEvent, response: BundleResponse): CalendarEvent {
    const start = toLocalDateTime(event.start);
    const end = toLocalDateTime(event.end);
    const excludedDates: DayString[] = [];

    for (const cell of [...(response.weeks?.flat() ?? []), ...(response.days ?? [])]) {
        if (cell === null || cell.date < start.slice(0, 10) || cell.date > end.slice(0, 10)) continue;

        const ids = [...(cell.events ?? []), ...(cell.allDay ?? []), ...(cell.hours?.flat() ?? [])];
        if (!ids.includes(event.id)) excludedDates.push(cell.date);
    }

    return {
        id: event.id,
        title: event.title ?? '',
        description: event.description,
        start,
        end,
        allDay: event.allDay,
        color: event.color,
        readOnly: event.readOnly ?? false,
        excludedDates,
    };
}

function toBundle(event: Partial<CalendarEventInput>): Record<string, unknown> {
    const { start, end, ...rest } = event;

    return {
        ...rest,
        ...(start === undefined ? {} : { startDate: start }),
        ...(end === undefined ? {} : { endDate: end }),
    };
}
