<script setup>
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: String, default: '' },
    label: { type: String, default: null },
    error: { type: String, default: null },
    hint: { type: String, default: null },
    rows: { type: Number, default: 3 },
    placeholder: { type: String, default: '' },
    required: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    id: { type: String, default: null },
});

const emit = defineEmits(['update:modelValue']);
const inputId = computed(() => props.id || `textarea-${Math.random().toString(36).slice(2, 9)}`);
const value = computed({
    get: () => props.modelValue,
    set: (val) => emit('update:modelValue', val),
});
</script>

<template>
    <div>
        <label v-if="label" :for="inputId" class="field-label">
            {{ label }} <span v-if="required" class="text-rose-500">*</span>
        </label>
        <textarea
            :id="inputId"
            v-model="value"
            :rows="rows"
            :placeholder="placeholder"
            :disabled="disabled"
            class="field"
            :class="error ? 'field-error' : ''"
            v-bind="$attrs"
        />
        <p v-if="error" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ error }}</p>
        <p v-else-if="hint" class="mt-1.5 text-xs text-ink-muted">{{ hint }}</p>
    </div>
</template>
