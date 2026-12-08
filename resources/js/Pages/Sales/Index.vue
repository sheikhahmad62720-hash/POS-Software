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
import { Banknote, ReceiptText, Search, TrendingDown, Wallet } from 'lucide-vue-next';

const props = defineProps({
    sales: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    canViewAll: { type: Boolean, default: false },
    canVoid: { type: Boolean, default: false },
    canReturn: { type: Boolean, default: false },
});

const { money, dateTime } = useFormat();

const filters = reactive({
    search: props.filters.search || '',
    status: props.filters.status || '',
    payment_status: props.filters.payment_status || '',
    from: props.filters.from || '',
    to: props.filters.to || '',
});

function applyFilters() {
    router.get(route('sales.index'), {
        search: filters.search || undefined,
        status: filters.status || undefined,
        payment_status: filters.payment_status || undefined,
        from: filters.from || undefined,
        to: filters.to || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
}

watch(filters.search, useDebounce(applyFilters, 300));

const paymentVariants = {
    paid: 'success',
    partial: 'warning',
    unpaid: 'danger',
};

const statusVariants = {
    completed: 'success',
    voided: 'danger',
};
</script>

<template>
    <Head title="Sales" />
    <AppLayout>
        <PageHeader
            title="Sales"
            :subtitle="canViewAll ? 'Every completed bill across the mart, with live payment status.' : 'Your completed sales and their payment status.'"
        >
            <template #actions>
                <Button v-if="canReturn" variant="secondary" size="sm" :href="route('returns.index')">Sales returns</Button>
                <Button size="sm" :href="route('pos.index')">New sale</Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-3">
            <StatCard label="Sales in period" :value="money(summary.total)" :icon="Banknote" accent="brand" />
            <StatCard label="Outstanding due" :value="money(summary.due)" :icon="TrendingDown" accent="rose" />
            <StatCard label="Transactions" :value="String(summary.transactions ?? 0)" :icon="ReceiptText" accent="sky" />
        </div>

        <Card class="mt-5" :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-5">
                <div class="relative xl:col-span-2">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="filters.search" type="search" class="field pl-9" placeholder="Search invoice, customer or cashier" aria-label="Search sales" />
                </div>
                <select v-model="filters.status" class="field" aria-label="Filter by status" @change="applyFilters">
                    <option value="">All statuses</option>
                    <option value="completed">Completed</option>
                    <option value="voided">Voided</option>
                </select>
                <select v-model="filters.payment_status" class="field" aria-label="Filter by payment status" @change="applyFilters">
                    <option value="">All payments</option>
                    <option value="paid">Paid</option>
                    <option value="partial">Partial</option>
                    <option value="unpaid">Unpaid</option>
                </select>
                <div class="grid grid-cols-2 gap-2">
                    <input v-model="filters.from" type="date" class="field" aria-label="From date" @change="applyFilters" />
                    <input v-model="filters.to" type="date" class="field" aria-label="To date" @change="applyFilters" />
                </div>
            </div>

            <div v-if="sales.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Customer</th>
                            <th v-if="canViewAll">Cashier</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Paid</th>
                            <th class="text-right">Due</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th class="text-right">Date</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="sale in sales.data" :key="sale.id">
                            <td>
                                <Link :href="route('sales.show', sale.id)" class="font-semibold text-brand-700 hover:underline dark:text-brand-400">
                                    {{ sale.invoice_no }}
                                </Link>
                            </td>
                            <td class="text-ink-muted">{{ sale.customer }}</td>
                            <td v-if="canViewAll" class="text-ink-muted">{{ sale.cashier || '—' }}</td>
                            <td class="text-right font-semibold">{{ money(sale.total) }}</td>
                            <td class="text-right text-ink-muted">{{ money(sale.paid) }}</td>
                            <td class="text-right" :class="sale.due > 0 ? 'font-semibold text-rose-600 dark:text-rose-400' : 'text-ink-muted'">{{ money(sale.due) }}</td>
                            <td><Badge :variant="paymentVariants[sale.payment_status] || 'neutral'" dot>{{ sale.payment_status }}</Badge></td>
                            <td><Badge :variant="statusVariants[sale.status] || 'neutral'" dot>{{ sale.status }}</Badge></td>
                            <td class="text-right text-xs text-ink-muted">{{ dateTime(sale.sale_date) }}</td>
                            <td class="text-right">
                                <Button variant="ghost" size="xs" :href="route('sales.show', sale.id)">View</Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-else
                :icon="ReceiptText"
                title="No sales in this period"
                :description="filters.search || filters.status || filters.payment_status ? 'Try adjusting your filters or date range.' : 'Completed sales will appear here automatically.'"
            />

            <Pagination :paginator="sales" />
        </Card>
    </AppLayout>
</template>
