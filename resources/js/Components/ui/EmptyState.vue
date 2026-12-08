<script setup>
import { Inbox } from 'lucide-vue-next';

defineProps({
    title: { type: String, default: 'Nothing here yet' },
    description: { type: String, default: 'Records will appear here once they are created.' },
    icon: { type: Object, default: null },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
        <div class="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-surface-muted text-ink-soft ring-1 ring-line">
            <component :is="icon || Inbox" class="h-6 w-6" />
        </div>
        <h3 class="font-display text-base font-semibold text-ink">{{ title }}</h3>
        <p class="mt-1 max-w-sm text-sm text-ink-muted">{{ description }}</p>
        <div v-if="$slots.action" class="mt-5">
            <slot name="action" />
        </div>
    </div>
</template>
