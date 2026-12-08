<script setup>
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

defineProps({
    paginator: { type: Object, required: true },
});
</script>

<template>
    <div v-if="paginator.last_page > 1" class="flex flex-col gap-3 border-t border-line px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-xs text-ink-muted">
            Showing <span class="font-semibold text-ink">{{ paginator.from ?? 0 }}</span>
            to <span class="font-semibold text-ink">{{ paginator.to ?? 0 }}</span>
            of <span class="font-semibold text-ink">{{ paginator.total }}</span> records
        </p>
        <div class="flex items-center gap-1">
            <Link
                v-if="paginator.prev_page_url"
                :href="paginator.prev_page_url"
                preserve-scroll
                class="inline-flex h-8 items-center gap-1 rounded-lg border border-line px-2.5 text-xs font-medium text-ink-muted transition hover:bg-surface-muted hover:text-ink"
            >
                <ChevronLeft class="h-3.5 w-3.5" /> Prev
            </Link>
            <span v-else class="inline-flex h-8 items-center gap-1 rounded-lg border border-line px-2.5 text-xs font-medium text-ink-soft opacity-50">
                <ChevronLeft class="h-3.5 w-3.5" /> Prev
            </span>

            <div class="hidden items-center gap-1 sm:flex">
                <template v-for="(link, index) in paginator.links.slice(1, -1)" :key="index">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg px-2 text-xs font-semibold transition"
                        :class="link.active ? 'bg-brand-600 text-white' : 'text-ink-muted hover:bg-surface-muted hover:text-ink'"
                        v-html="link.label"
                    />
                    <span v-else class="inline-flex h-8 min-w-8 items-center justify-center px-1 text-xs text-ink-soft" v-html="link.label" />
                </template>
            </div>

            <Link
                v-if="paginator.next_page_url"
                :href="paginator.next_page_url"
                preserve-scroll
                class="inline-flex h-8 items-center gap-1 rounded-lg border border-line px-2.5 text-xs font-medium text-ink-muted transition hover:bg-surface-muted hover:text-ink"
            >
                Next <ChevronRight class="h-3.5 w-3.5" />
            </Link>
            <span v-else class="inline-flex h-8 items-center gap-1 rounded-lg border border-line px-2.5 text-xs font-medium text-ink-soft opacity-50">
                Next <ChevronRight class="h-3.5 w-3.5" />
            </span>
        </div>
    </div>
</template>
