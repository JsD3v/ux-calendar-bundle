import type { CalendarView, DayString, LocalDateTime } from './types';

/*
 * Days and wall-clock times are plain strings, and all arithmetic goes through
 * UTC. Going through the browser's own timezone would move events for visitors
 * abroad, and break on days that last 23 or 25 hours.
 */

const DAY = 86_400_000;
const pad = (value: number): string => String(value).padStart(2, '0');
const toUtc = (value: string): number => Date.parse(`${value.length === 10 ? `${value}T00:00` : value}Z`);
const fromUtc = (time: number): LocalDateTime => new Date(time).toISOString().slice(0, 16);

export const dayOf = (value: LocalDateTime): DayString => value.slice(0, 10);
export const timeOf = (value: LocalDateTime): string => value.slice(11, 16);
export const hourOf = (value: LocalDateTime): number => Number(value.slice(11, 13));

/** Drops the seconds and the offset: `2025-01-15T10:00:00+01:00` is 10:00. */
export const toLocalDateTime = (value: string): LocalDateTime => value.slice(0, 16);

export const isDay = (value: string): boolean =>
    /^\d{4}-\d{2}-\d{2}$/.test(value) && !Number.isNaN(toUtc(value)) && fromUtc(toUtc(value)).startsWith(value);

export const addDays = (day: DayString, count: number): DayString => fromUtc(toUtc(day) + count * DAY).slice(0, 10);

export const daysBetween = (from: DayString, to: DayString): number => Math.round((toUtc(to) - toUtc(from)) / DAY);

export const shift = (value: LocalDateTime, days: number, hours = 0): LocalDateTime =>
    fromUtc(toUtc(value) + days * DAY + hours * 3_600_000);

/** Moves by whole months, staying in the target month: Jan 31 + 1 is Feb 28. */
export function addMonths(day: DayString, count: number): DayString {
    const date = new Date(toUtc(day));
    const target = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + count, 1));
    const last = new Date(Date.UTC(target.getUTCFullYear(), target.getUTCMonth() + 1, 0)).getUTCDate();

    return `${target.toISOString().slice(0, 8)}${pad(Math.min(date.getUTCDate(), last))}`;
}

/** Today where the visitor is, or in the given timezone. */
export function today(timeZone?: string): DayString {
    const parts = new Intl.DateTimeFormat('en-US', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' })
        .formatToParts(new Date());
    const part = (type: string) => parts.find((candidate) => candidate.type === type)?.value ?? '';

    return `${part('year')}-${part('month')}-${part('day')}`;
}

/** Weeks start on Monday, as in the bundle. */
export const startOfWeek = (day: DayString): DayString => addDays(day, -((new Date(toUtc(day)).getUTCDay() + 6) % 7));

export function daysOf(view: CalendarView, date: DayString): DayString[] {
    if (view === 'day') return [date];

    const first = startOfWeek(view === 'week' ? date : `${date.slice(0, 7)}-01`);
    const monthEnd = addDays(addMonths(`${date.slice(0, 7)}-01`, 1), -1);
    const count = view === 'week' ? 7 : Math.ceil((daysBetween(first, monthEnd) + 1) / 7) * 7;

    return Array.from({ length: count }, (_, index) => addDays(first, index));
}

export const move = (view: CalendarView, date: DayString, direction: 1 | -1): DayString =>
    view === 'month' ? addMonths(date, direction) : addDays(date, direction * (view === 'week' ? 7 : 1));

export const format = (day: DayString, locale: string | undefined, options: Intl.DateTimeFormatOptions): string =>
    new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' }).format(new Date(toUtc(day)));
