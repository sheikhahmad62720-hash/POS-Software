<script setup>
defineProps({
    label: { type: String, required: true },
    value: { type: String, default: '—' },
    hint: { type: String, default: null },
    icon: { type: Object, default: null },
    accent: { type: String, default: 'brand' },
});

const accents = {
    brand: 'bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300',
    amber: 'bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-300',
    rose: 'bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-300',
    sky: 'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-300',
    violet: 'bg-violet-50 text-violet-600 dark:bg-violet-500/10 dark:text-violet-300',
    slate: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
};
</script>

<template>
    <div class="card p-5">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="truncate text-sm font-medium text-ink-muted">{{ label }}</p>
                <p class="mt-2 font-display text-2xl font-bold tracking-tight text-ink">{{ value }}</p>
                <p v-if="hint" class="mt-1.5 text-xs text-ink-muted">{{ hint }}</p>
            </div>
            <div v-if="icon" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl" :class="accents[accent] || accents.brand">
                <component :is="icon" class="h-5 w-5" />
            </div>
        </div>
    </div>
</template>
