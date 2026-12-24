export type CalendarView = 'month' | 'week' | 'day';

/** A day, `YYYY-MM-DD`. */
export type DayString = string;

/**
 * A wall-clock time, `YYYY-MM-DDTHH:mm`, without any offset: the calendar shows
 * the time its owner wrote, wherever the visitor is.
 */
export type LocalDateTime = string;

export interface CalendarEvent {
    id: string | number;
    title: string;
    start: LocalDateTime;
    /** Inclusive: an all-day event ends on the last day it covers. */
    end: LocalDateTime;
    allDay: boolean;
    description?: string | null;
    color?: string | null;
    /** Shown, but neither editable nor draggable. */
    readOnly?: boolean;
    /** Days on which a multi-day event does not take place. */
    excludedDates?: DayString[];
}

export type CalendarEventInput = Pick<CalendarEvent, 'title' | 'start' | 'end' | 'allDay' | 'description' | 'color'>;

/**
 * Where the events come from. Implement it for your own back end, or use
 * `createBundleAdapter()` for ux-calendar-bundle.
 *
 * Without `create`, `update` or `remove`, the component does not offer the
 * matching action.
 */
export interface CalendarAdapter {
    /** Returns the events overlapping the view around `date`. */
    load(view: CalendarView, date: DayString, signal?: AbortSignal): Promise<CalendarEvent[]>;
    create?(event: CalendarEventInput): Promise<unknown>;
    update?(id: CalendarEvent['id'], changes: Partial<CalendarEventInput>): Promise<unknown>;
    remove?(id: CalendarEvent['id']): Promise<unknown>;
}

export interface Violation {
    field: string;
    message: string;
}
