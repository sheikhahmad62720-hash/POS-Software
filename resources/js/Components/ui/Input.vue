<script setup>
import { computed, ref } from 'vue';
import { Eye, EyeOff } from 'lucide-vue-next';

const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    label: { type: String, default: null },
    error: { type: String, default: null },
    hint: { type: String, default: null },
    type: { type: String, default: 'text' },
    placeholder: { type: String, default: '' },
    required: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    autofocus: { type: Boolean, default: false },
    inputmode: { type: String, default: undefined },
    step: { type: [String, Number], default: undefined },
    min: { type: [String, Number], default: undefined },
    max: { type: [String, Number], default: undefined },
    id: { type: String, default: null },
});

const emit = defineEmits(['update:modelValue']);
const reveal = ref(false);

const inputType = computed(() => {
    if (props.type !== 'password') return props.type;
    return reveal.value ? 'text' : 'password';
});

const inputId = computed(() => props.id || `field-${Math.random().toString(36).slice(2, 9)}`);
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
        <div class="relative">
            <input
                :id="inputId"
                v-model="value"
                :type="inputType"
                :placeholder="placeholder"
                :disabled="disabled"
                :autofocus="autofocus"
                :inputmode="inputmode"
                :step="step"
                :min="min"
                :max="max"
                class="field"
                :class="[
                    error ? 'field-error' : '',
                    $slots.prefix ? 'pl-10' : '',
                    type === 'password' ? 'pr-10' : '',
                ]"
                v-bind="$attrs"
            />
            <span v-if="$slots.prefix" class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-soft">
                <slot name="prefix" />
            </span>
            <button
                v-if="type === 'password'"
                type="button"
                class="absolute inset-y-0 right-0 flex items-center px-3 text-ink-muted hover:text-ink"
                tabindex="-1"
                @click="reveal = !reveal"
            >
                <EyeOff v-if="reveal" class="h-4 w-4" />
                <Eye v-else class="h-4 w-4" />
            </button>
        </div>
        <p v-if="error" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ error }}</p>
        <p v-else-if="hint" class="mt-1.5 text-xs text-ink-muted">{{ hint }}</p>
    </div>
</template>
