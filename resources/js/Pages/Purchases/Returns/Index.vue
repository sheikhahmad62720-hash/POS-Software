<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useDebounce, useFormat } from '@/lib/format';
import { ArrowLeft, RotateCcw, Search } from 'lucide-vue-next';

const props = defineProps({
    returns: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
});

const { money, dateTime } = useFormat();

const search = ref(props.filters.search || '');
const filters = reactive({ from: props.filters.from || '', to: props.filters.to || '' });

function applyFilters() {
    router.get(
        route('purchase-returns.index'),
        {
            search: search.value || undefined,
            from: filters.from || undefined,
            to: filters.to || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(search, useDebounce(() => applyFilters(), 300));
watch(() => [filters.from, filters.to], () => applyFilters());

const statusVariant = (status) => ({ completed: 'success', cancelled: 'danger' }[status] || 'neutral');
</script>

<template>
    <Head title="Purchase returns" />
    <AppLayout>
        <PageHeader title="Purchase returns" subtitle="Track goods returned to suppliers and their stock impact.">
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('purchases.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    Purchases
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Returns in view</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ summary.count || 0 }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Value in view</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(summary.total) }}</p>
            </div>
        </div>

        <Card class="mt-5" :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-3">
                <div class="relative">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="search" type="search" class="field pl-9" placeholder="Search return, supplier or invoice" aria-label="Search purchase returns" />
                </div>
                <input v-model="filters.from" type="date" class="field" aria-label="From date" />
                <input v-model="filters.to" type="date" class="field" aria-label="To date" />
            </div>

            <div v-if="returns.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Return</th>
                            <th>Purchase</th>
                            <th>Supplier</th>
                            <th class="text-right">Value</th>
                            <th>Status</th>
                            <th>Returned</th>
                            <th class="text-right"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in returns.data" :key="item.id">
                            <td>
                                <Link :href="route('purchase-returns.show', item.id)" class="font-semibold text-ink hover:text-brand-700">{{ item.return_no }}</Link>
                                <p class="text-xs text-ink-muted">by {{ item.creator || 'System' }}</p>
                            </td>
                            <td>
                                <Link v-if="item.purchase_invoice" :href="route('purchases.index', { search: item.purchase_invoice })" class="text-ink hover:text-brand-700">{{ item.purchase_invoice }}</Link>
                                <span v-else>—</span>
                            </td>
                            <td>{{ item.supplier || '—' }}</td>
                            <td class="text-right font-semibold">{{ money(item.total_amount) }}</td>
                            <td><Badge :variant="statusVariant(item.status)">{{ item.status }}</Badge></td>
                            <td class="text-xs text-ink-muted">{{ dateTime(item.returned_at) }}</td>
                            <td class="text-right">
                                <Button variant="ghost" size="xs" :href="route('purchase-returns.show', item.id)">View</Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState v-else :icon="RotateCcw" title="No purchase returns found" description="Open a received purchase to return items to the supplier." />

            <Pagination :paginator="returns" />
        </Card>
    </AppLayout>
</template>
