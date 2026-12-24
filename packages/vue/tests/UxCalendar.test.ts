import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { CalendarApiError, UxCalendar, type CalendarAdapter, type CalendarEvent } from '../src';

const base = { allDay: false, description: null, color: null };
const fixtures: CalendarEvent[] = [
    { ...base, id: 1, title: '<b>Meeting</b>', start: '2025-01-15T10:30', end: '2025-01-15T11:30' },
    { ...base, id: 2, title: 'Fair', start: '2025-01-13T00:00', end: '2025-01-16T23:59', allDay: true, excludedDates: ['2025-01-15'] },
    { ...base, id: 'google:x', title: 'External', start: '2025-01-15T12:00', end: '2025-01-15T13:00', readOnly: true },
];

async function calendar(adapter: Partial<CalendarAdapter> = {}, props = {}) {
    const full = { load: vi.fn(async () => fixtures), create: vi.fn(async () => {}), update: vi.fn(async () => {}), remove: vi.fn(async () => {}), ...adapter };
    const wrapper = mount(UxCalendar, { props: { adapter: full, date: '2025-01-15', locale: 'en', ...props } });
    await flushPromises();

    return { wrapper, adapter: full };
}

describe('UxCalendar', () => {
    it('places events on their days, escaped, and skips excluded ones', async () => {
        const { wrapper } = await calendar();
        expect(wrapper.find('h2').text()).toBe('January 2025');
        expect(wrapper.findAll('.uxc-month [data-date]')).toHaveLength(31);
        expect(wrapper.find('[data-date="2025-01-15"]').text()).toContain('<b>Meeting</b>');
        expect(wrapper.findAll('[data-event-id="2"]').map((e) => e.element.closest('[data-date]')?.getAttribute('data-date')))
            .toEqual(['2025-01-13', '2025-01-14', '2025-01-16']);
    });

    it('navigates and switches views', async () => {
        const { wrapper, adapter } = await calendar();
        await wrapper.get('[aria-label="Next"]').trigger('click');
        expect(wrapper.emitted('update:date')).toEqual([['2025-02-15']]);
        await wrapper.setProps({ date: '2025-02-15' });
        await wrapper.setProps({ date: '2025-01-15', view: 'week' });
        await flushPromises();
        expect(adapter.load).toHaveBeenLastCalledWith('week', '2025-01-15', expect.any(AbortSignal));
        expect(wrapper.get('[data-date="2025-01-15"][data-hour="10"]').text()).toContain('Meeting');
    });

    it('moves an event by day and hour, keeping its minutes', async () => {
        const { wrapper, adapter } = await calendar({}, { view: 'week' });
        await wrapper.get('[data-event-id="1"]').trigger('dragstart');
        await wrapper.get('[data-date="2025-01-17"][data-hour="8"]').trigger('drop');
        expect(adapter.update).toHaveBeenCalledWith(1, { start: '2025-01-17T08:30', end: '2025-01-17T09:30' });
    });

    it('puts an event back when the move is refused', async () => {
        const { wrapper } = await calendar({ update: async () => { throw new Error('refused'); } });
        await wrapper.get('[data-event-id="1"]').trigger('dragstart');
        await wrapper.get('[data-date="2025-01-20"]').trigger('drop');
        await flushPromises();
        expect(wrapper.get('[data-date="2025-01-15"]').text()).toContain('Meeting');
        expect(wrapper.find('[role="alert"]').exists()).toBe(true);
        expect(wrapper.emitted('error')).toHaveLength(1);
    });

    it('leaves read-only events alone', async () => {
        const { wrapper } = await calendar();
        const external = wrapper.get('[data-event-id="google:x"]');
        expect(external.attributes('draggable')).toBe('false');
        await external.trigger('click');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.emitted('event-click')).toHaveLength(1);
    });

    it('creates an event, showing the violations of the server first', async () => {
        const create = vi.fn().mockRejectedValueOnce(new CalendarApiError('no', 422, [{ field: 'title', message: 'Too vague' }])).mockResolvedValue({});
        const { wrapper } = await calendar({ create });
        await wrapper.get('[data-date="2025-01-20"] .uxc-daynumber').trigger('click');
        await wrapper.get('[name="title"]').setValue('  Lunch ');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.get('[role="alert"]').text()).toContain('Too vague');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(create).toHaveBeenLastCalledWith(expect.objectContaining({ title: 'Lunch', start: '2025-01-20T09:00', end: '2025-01-20T10:00' }));
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('refuses an end before the start', async () => {
        const { wrapper, adapter } = await calendar();
        await wrapper.get('[data-event-id="1"]').trigger('click');
        await wrapper.get('[name="end"]').setValue('2025-01-14T10:00');
        await wrapper.get('form').trigger('submit');
        expect(adapter.update).not.toHaveBeenCalled();
    });

    it('ignores a late answer for a month already left', async () => {
        const answers: Array<(events: CalendarEvent[]) => void> = [];
        const { wrapper } = await calendar({ load: () => new Promise((resolve) => answers.push(resolve)) });
        await wrapper.setProps({ date: '2025-02-15' });
        answers[1]!([{ ...fixtures[0]!, title: 'February', start: '2025-02-10T10:00', end: '2025-02-10T11:00' }]);
        await flushPromises();
        answers[0]!(fixtures);
        await flushPromises();
        expect(wrapper.text()).toContain('February');
        expect(wrapper.text()).not.toContain('Meeting');
    });

    it('offers nothing the adapter cannot do', async () => {
        const { wrapper } = await calendar({ create: undefined, update: undefined, remove: undefined }, { colorScheme: 'dark' });
        expect(wrapper.attributes('data-color-scheme')).toBe('dark');
        expect(wrapper.find('.uxc-toolbar .uxc-primary').exists()).toBe(false);
        expect(wrapper.find('[draggable="true"]').exists()).toBe(false);
    });
});
