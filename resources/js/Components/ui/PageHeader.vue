<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    breadcrumbs: { type: Array, default: () => [] },
});
</script>

<template>
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <nav v-if="breadcrumbs.length" class="mb-2 flex items-center gap-1.5 text-xs text-ink-muted">
                <template v-for="(crumb, index) in breadcrumbs" :key="index">
                    <span v-if="index > 0" class="text-ink-soft">/</span>
                    <a v-if="crumb.href" :href="crumb.href" class="transition hover:text-ink">{{ crumb.label }}</a>
                    <span v-else class="text-ink">{{ crumb.label }}</span>
                </template>
            </nav>
            <h1 class="font-display text-2xl font-bold tracking-tight text-ink sm:text-[28px]">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1 text-sm text-ink-muted">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
