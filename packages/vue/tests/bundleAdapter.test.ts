import { describe, expect, it, vi } from 'vitest';
import { CalendarApiError, createBundleAdapter } from '../src';

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status });
const event = { id: 7, title: 'Salon', description: null, start: '2025-01-14T00:00:00+01:00', end: '2025-01-16T23:59:59+01:00', allDay: true, color: '#ff0000' };

describe('createBundleAdapter', () => {
    it('reads events and recovers excluded dates from the grid', async () => {
        const fetch = vi.fn(async () => json({
            timezone: 'Europe/Paris', events: [event, { ...event, id: 'google:abc', readOnly: true, source: 'google' }],
            days: ['14', '15', '16'].map((day) => ({ date: `2025-01-${day}`, allDay: day === '15' ? ['google:abc'] : [7, 'google:abc'], hours: [] })),
        }));
        const events = await createBundleAdapter({ baseUrl: 'https://api.test/events/', fetch }).load('week', '2025-01-15');

        expect(fetch).toHaveBeenCalledWith('https://api.test/events/api/events?view=week&date=2025-01-15', expect.objectContaining({ credentials: 'include' }));
        expect(events[0]).toMatchObject({ id: 7, start: '2025-01-14T00:00', end: '2025-01-16T23:59', readOnly: false, excludedDates: ['2025-01-15'] });
        expect(events[1]).toMatchObject({ id: 'google:abc', readOnly: true, excludedDates: [] });
    });

    it('sends the CSRF token back on writes, with the names the bundle expects', async () => {
        const fetch = vi.fn<typeof globalThis.fetch>()
            .mockResolvedValueOnce(json({ events: [], timezone: 'UTC', csrfToken: 'token' }))
            .mockResolvedValueOnce(json(event))
            .mockResolvedValueOnce(new Response(null, { status: 204 }));
        const adapter = createBundleAdapter({ fetch });
        await adapter.load('month', '2025-01-15');
        await adapter.update(7, { start: '2025-01-15T10:00' });
        await adapter.remove(7);

        const [url, init] = fetch.mock.calls[1]!;
        expect([url, init?.method, init?.body]).toEqual(['/events/api/events/7', 'PATCH', '{"startDate":"2025-01-15T10:00"}']);
        expect(init?.headers).toMatchObject({ 'X-CSRF-Token': 'token', 'Content-Type': 'application/json' });
        expect(fetch.mock.calls[2]![1]?.method).toBe('DELETE');
    });

    it('reports violations, and answers that are not JSON', async () => {
        const violations = [{ field: 'title', message: 'Required' }];
        const refused = createBundleAdapter({ fetch: async () => json({ error: 'Validation failed.', violations }, 422) });
        await expect(refused.create({ title: '', start: '', end: '', allDay: false })).rejects.toMatchObject({ status: 422, violations });

        const login = createBundleAdapter({ fetch: async () => new Response('<html>Login</html>') });
        await expect(login.load('month', '2025-01-15')).rejects.toBeInstanceOf(CalendarApiError);
    });
});
