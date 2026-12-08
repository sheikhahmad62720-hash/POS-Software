<script setup>
import Modal from './Modal.vue';
import Button from './Button.vue';

defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, default: 'Are you sure?' },
    message: { type: String, default: 'This action cannot be undone.' },
    confirmLabel: { type: String, default: 'Confirm' },
    variant: { type: String, default: 'danger' },
    processing: { type: Boolean, default: false },
});

const emit = defineEmits(['confirm', 'close']);
</script>

<template>
    <Modal :show="show" max-width="sm" @close="$emit('close')">
        <div class="p-5">
            <h3 class="font-display text-lg font-semibold text-ink">{{ title }}</h3>
            <p class="mt-2 text-sm leading-relaxed text-ink-muted">{{ message }}</p>
        </div>
        <div class="flex justify-end gap-2 border-t border-line bg-surface-muted/50 px-5 py-3.5">
            <Button variant="secondary" @click="$emit('close')">Cancel</Button>
            <Button :variant="variant" :loading="processing" @click="$emit('confirm')">{{ confirmLabel }}</Button>
        </div>
    </Modal>
</template>
