import { dayOf, hourOf } from './dates';
import type { CalendarEvent, DayString } from './types';

export const occursOn = (event: CalendarEvent, day: DayString): boolean =>
    dayOf(event.start) <= day && day <= dayOf(event.end) && !event.excludedDates?.includes(day);

export const compare = (a: CalendarEvent, b: CalendarEvent): number =>
    Number(b.allDay) - Number(a.allDay) || a.start.localeCompare(b.start) || a.title.localeCompare(b.title);

/** On its later days, a multi-day event is shown from midnight. */
export const hourOn = (event: CalendarEvent, day: DayString): number =>
    dayOf(event.start) === day ? hourOf(event.start) : 0;
