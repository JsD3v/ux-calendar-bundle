import { describe, expect, it } from 'vitest';
import { addMonths, daysBetween, daysOf, isDay, shift, startOfWeek, toLocalDateTime } from '../src/dates';

describe('dates', () => {
    it('keeps the wall-clock time of the server', () => {
        expect(toLocalDateTime('2025-01-15T10:00:00+01:00')).toBe('2025-01-15T10:00');
    });

    it('is not disturbed by daylight saving changes', () => {
        // New York, where these tests run, changed on 2025-03-09.
        expect(shift('2025-03-08T02:30', 1)).toBe('2025-03-09T02:30');
        expect(daysBetween('2025-03-08', '2025-03-10')).toBe(2);
    });

    it('stays in the target month', () => {
        expect(addMonths('2025-01-31', 1)).toBe('2025-02-28');
        expect(addMonths('2025-01-15', -1)).toBe('2024-12-15');
    });

    it('builds whole weeks starting on Monday', () => {
        expect(startOfWeek('2025-01-19')).toBe('2025-01-13');
        const month = daysOf('month', '2025-01-15');
        expect([month[0], month.at(-1), month.length]).toEqual(['2024-12-30', '2025-02-02', 35]);
        expect(daysOf('month', '2021-02-10')).toHaveLength(28);
    });

    it('rejects impossible days', () => {
        expect([isDay('2025-02-28'), isDay('2025-02-31'), isDay('nope')]).toEqual([true, false, false]);
    });
});
