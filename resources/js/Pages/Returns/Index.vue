<script setup>
import { reactive, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useDebounce, useFormat } from '@/lib/format';
import { RotateCcw, Search, Undo2 } from 'lucide-vue-next';

const props = defineProps({
    returns: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
});

const { money, dateTime } = useFormat();

const filters = reactive({
    search: props.filters.search || '',
    from: props.filters.from || '',
    to: props.filters.to || '',
});

function applyFilters() {
    router.get(route('returns.index'), {
        search: filters.search || undefined,
        from: filters.from || undefined,
        to: filters.to || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
}

watch(filters.search, useDebounce(applyFilters, 300));
</script>

<template>
    <Head title="Sales returns" />
    <AppLayout>
        <PageHeader title="Sales returns" subtitle="Refund or credit returned goods while keeping stock and dues accurate.">
            <template #actions>
                <Button size="sm" :href="route('returns.create')">
                    <template #icon><RotateCcw class="h-4 w-4" /></template>
                    New return
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2">
            <StatCard label="Refunded in period" :value="money(summary.refunded)" :icon="Undo2" accent="rose" />
            <StatCard label="Return transactions" :value="String(summary.total ?? 0)" :icon="RotateCcw" accent="brand" />
        </div>

        <Card class="mt-5" :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="relative xl:col-span-2">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="filters.search" type="search" class="field pl-9" placeholder="Search return or invoice number" aria-label="Search returns" />
                </div>
                <input v-model="filters.from" type="date" class="field" aria-label="From date" @change="applyFilters" />
                <input v-model="filters.to" type="date" class="field" aria-label="To date" @change="applyFilters" />
            </div>

            <div v-if="returns.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Return</th>
                            <th>Invoice</th>
                            <th>Processed by</th>
                            <th>Refund method</th>
                            <th class="text-right">Refund</th>
                            <th>Status</th>
                            <th class="text-right">Date</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in returns.data" :key="item.id">
                            <td>
                                <Link :href="route('returns.show', item.id)" class="font-semibold text-brand-700 hover:underline dark:text-brand-400">{{ item.return_no }}</Link>
                            </td>
                            <td>
                                <Link v-if="item.sale_id" :href="route('sales.show', item.sale_id)" class="text-ink-muted hover:underline">{{ item.invoice_no || '—' }}</Link>
                                <span v-else class="text-ink-muted">—</span>
                            </td>
                            <td class="text-ink-muted">{{ item.cashier || '—' }}</td>
                            <td class="text-ink-muted">{{ item.refund_method || 'No refund' }}</td>
                            <td class="text-right font-semibold">{{ money(item.refund_amount) }}</td>
                            <td><Badge :variant="item.status === 'completed' ? 'success' : 'neutral'" dot>{{ item.status }}</Badge></td>
                            <td class="text-right text-xs text-ink-muted">{{ dateTime(item.returned_at) }}</td>
                            <td class="text-right">
                                <Button variant="ghost" size="xs" :href="route('returns.show', item.id)">View</Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-else
                :icon="RotateCcw"
                title="No returns in this period"
                description="Process a return from a completed sale to see it listed here."
            />

            <Pagination :paginator="returns" />
        </Card>
    </AppLayout>
</template>
