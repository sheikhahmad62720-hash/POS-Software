<script setup>
defineProps({
    title: { type: String, default: null },
    description: { type: String, default: null },
    padded: { type: Boolean, default: true },
});
</script>

<template>
    <section class="card overflow-hidden">
        <header v-if="title || $slots.header || $slots.actions" class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <div>
                <slot name="header">
                    <h2 class="font-display text-base font-semibold text-ink">{{ title }}</h2>
                    <p v-if="description" class="mt-0.5 text-sm text-ink-muted">{{ description }}</p>
                </slot>
            </div>
            <div v-if="$slots.actions" class="flex items-center gap-2">
                <slot name="actions" />
            </div>
        </header>
        <div :class="padded ? 'p-5' : ''">
            <slot />
        </div>
        <footer v-if="$slots.footer" class="border-t border-line bg-surface-muted/50 px-5 py-3">
            <slot name="footer" />
        </footer>
    </section>
</template>
