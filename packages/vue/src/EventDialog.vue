<script setup lang="ts">
import { computed, onMounted, reactive, useId, useTemplateRef } from 'vue';
import { dayOf } from './dates';
import type { Messages } from './messages';
import type { CalendarEventInput, Violation } from './types';

const props = defineProps<{
    initial: CalendarEventInput;
    isNew: boolean;
    canSave: boolean;
    canDelete: boolean;
    busy: boolean;
    error: string | null;
    violations: Violation[];
    messages: Messages;
}>();
const emit = defineEmits<{ save: [event: CalendarEventInput]; delete: []; close: [] }>();

const id = useId();
const form = reactive({ ...props.initial, description: props.initial.description ?? '', color: props.initial.color ?? '#3788d8' });
const titleInput = useTemplateRef('titleInput');
const endBeforeStart = computed(() => (form.allDay ? dayOf(form.end) < dayOf(form.start) : form.end < form.start));

// Switching "all day" keeps both values: only the part shown changes.
const day = (field: 'start' | 'end') => computed({
    get: () => dayOf(form[field]),
    set: (value: string) => { form[field] = `${value}T${form[field].slice(11) || '00:00'}`; },
});
const startDay = day('start');
const endDay = day('end');

function submit(): void {
    if (endBeforeStart.value) return;

    emit('save', {
        ...form,
        title: form.title.trim(),
        start: form.allDay ? `${dayOf(form.start)}T00:00` : form.start,
        end: form.allDay ? `${dayOf(form.end)}T23:59` : form.end,
        description: form.description.trim() || null,
    });
}

onMounted(() => titleInput.value?.focus());
</script>

<template>
    <div class="uxc-backdrop" @mousedown.self="emit('close')" @keydown.esc.stop="emit('close')">
        <form class="uxc-dialog" role="dialog" aria-modal="true" :aria-labelledby="`${id}-heading`" @submit.prevent="submit">
            <h3 :id="`${id}-heading`">{{ isNew ? messages.newEvent : messages.editEvent }}</h3>

            <fieldset :disabled="busy || !canSave">
                <label>{{ messages.title }}
                    <input ref="titleInput" v-model="form.title" name="title" required maxlength="255">
                </label>
                <label class="uxc-check"><input v-model="form.allDay" type="checkbox" name="allDay"> {{ messages.allDay }}</label>
                <div class="uxc-row">
                    <label>{{ messages.start }}
                        <input v-if="form.allDay" v-model="startDay" type="date" name="start" required>
                        <input v-else v-model="form.start" type="datetime-local" name="start" required>
                    </label>
                    <label>{{ messages.end }}
                        <input v-if="form.allDay" v-model="endDay" type="date" name="end" required>
                        <input v-else v-model="form.end" type="datetime-local" name="end" required>
                    </label>
                </div>
                <label>{{ messages.description }}<textarea v-model="form.description" name="description" rows="3" /></label>
                <label>{{ messages.color }}<input v-model="form.color" type="color" name="color"></label>
            </fieldset>

            <ul v-if="endBeforeStart || error || violations.length" class="uxc-errors" role="alert">
                <li v-if="endBeforeStart">{{ messages.endBeforeStart }}</li>
                <li v-if="error">{{ error }}</li>
                <li v-for="violation in violations" :key="violation.field + violation.message">{{ violation.message }}</li>
            </ul>

            <div class="uxc-actions">
                <button v-if="canDelete" type="button" class="uxc-danger" :disabled="busy" @click="emit('delete')">{{ messages.delete }}</button>
                <span class="uxc-spacer" />
                <button type="button" @click="emit('close')">{{ messages.cancel }}</button>
                <button v-if="canSave" type="submit" class="uxc-primary" :disabled="busy">{{ messages.save }}</button>
            </div>
        </form>
    </div>
</template>
