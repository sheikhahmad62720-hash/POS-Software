<script setup>
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: [String, Number, null], default: '' },
    label: { type: String, default: null },
    error: { type: String, default: null },
    hint: { type: String, default: null },
    options: { type: Array, default: () => [] },
    placeholder: { type: String, default: 'Select an option' },
    required: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    id: { type: String, default: null },
});

const emit = defineEmits(['update:modelValue']);
const inputId = computed(() => props.id || `select-${Math.random().toString(36).slice(2, 9)}`);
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
        <select
            :id="inputId"
            v-model="value"
            :disabled="disabled"
            class="field"
            :class="error ? 'field-error' : ''"
            v-bind="$attrs"
        >
            <option value="">{{ placeholder }}</option>
            <option v-for="option in options" :key="option.value" :value="option.value">
                {{ option.label }}
            </option>
        </select>
        <p v-if="error" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ error }}</p>
        <p v-else-if="hint" class="mt-1.5 text-xs text-ink-muted">{{ hint }}</p>
    </div>
</template>
