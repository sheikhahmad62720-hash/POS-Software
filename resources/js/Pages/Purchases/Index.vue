<script setup>
import { reactive, ref, watch } from 'vue';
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
import { CheckCircle2, Clock3, Plus, Search, ShoppingCart, Truck, Wallet } from 'lucide-vue-next';

const props = defineProps({
    purchases: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    permissions: { type: Object, default: () => ({}) },
});

const { money, date } = useFormat();

const search = ref(props.filters.search || '');
const filters = reactive({
    status: props.filters.status || '',
    payment_status: props.filters.payment_status || '',
    from: props.filters.from || '',
    to: props.filters.to || '',
});

function applyFilters() {
    router.get(
        route('purchases.index'),
        {
            search: search.value || undefined,
            status: filters.status || undefined,
            payment_status: filters.payment_status || undefined,
            from: filters.from || undefined,
            to: filters.to || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(search, useDebounce(() => applyFilters(), 300));
watch(() => [filters.status, filters.payment_status, filters.from, filters.to], () => applyFilters());

const statusVariant = (status) => ({ draft: 'neutral', received: 'success', cancelled: 'danger' }[status] || 'neutral');
const paymentVariant = (status) => ({ paid: 'success', partial: 'warning', unpaid: 'danger' }[status] || 'neutral');
</script>

<template>
    <Head title="Purchases" />
    <AppLayout>
        <PageHeader title="Purchases" subtitle="Create purchase orders, receive stock and settle supplier balances.">
            <template #actions>
                <Button v-if="permissions.create" size="sm" :href="route('purchases.create')">
                    <template #icon><Plus class="h-4 w-4" /></template>
                    New purchase
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Purchase orders" :value="String(summary.orders || 0)" :icon="ShoppingCart" accent="brand" :hint="`${date(filters.from)} – ${date(filters.to)}`" />
            <StatCard label="Purchase value" :value="money(summary.total)" :icon="Truck" accent="sky" />
            <StatCard label="Paid" :value="money(summary.paid)" :icon="CheckCircle2" accent="violet" />
            <StatCard label="Outstanding" :value="money(summary.due)" :icon="Wallet" accent="amber" />
        </div>

        <Card class="mt-5" :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-6">
                <div class="relative xl:col-span-2">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="search" type="search" class="field pl-9" placeholder="Search invoice or supplier" aria-label="Search purchases" />
                </div>
                <select v-model="filters.status" class="field" aria-label="Filter purchase status">
                    <option value="">All statuses</option>
                    <option value="draft">Draft</option>
                    <option value="received">Received</option>
                    <option value="cancelled">Cancelled</option>
                </select>
                <select v-model="filters.payment_status" class="field" aria-label="Filter payment status">
                    <option value="">All payments</option>
                    <option value="unpaid">Unpaid</option>
                    <option value="partial">Partial</option>
                    <option value="paid">Paid</option>
                </select>
                <input v-model="filters.from" type="date" class="field" aria-label="From date" />
                <input v-model="filters.to" type="date" class="field" aria-label="To date" />
            </div>

            <div v-if="purchases.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Supplier</th>
                            <th>Date</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Paid</th>
                            <th class="text-right">Due</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th class="text-right"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="purchase in purchases.data" :key="purchase.id">
                            <td>
                                <Link :href="route('purchases.show', purchase.id)" class="font-semibold text-ink hover:text-brand-700">
                                    {{ purchase.invoice_no }}
                                </Link>
                                <p class="text-xs text-ink-muted">by {{ purchase.creator || 'System' }}</p>
                            </td>
                            <td>{{ purchase.supplier || '—' }}</td>
                            <td class="text-xs text-ink-muted">{{ date(purchase.purchase_date) }}</td>
                            <td class="text-right font-semibold">{{ money(purchase.total_amount) }}</td>
                            <td class="text-right text-ink-muted">{{ money(purchase.paid_amount) }}</td>
                            <td class="text-right" :class="purchase.due_amount > 0 ? 'font-semibold text-amber-600 dark:text-amber-400' : 'text-ink-muted'">{{ money(purchase.due_amount) }}</td>
                            <td><Badge :variant="paymentVariant(purchase.payment_status)">{{ purchase.payment_status }}</Badge></td>
                            <td><Badge :variant="statusVariant(purchase.status)">{{ purchase.status }}</Badge></td>
                            <td class="text-right">
                                <div class="flex items-center justify-end gap-1">
                                    <Button variant="ghost" size="xs" :href="route('purchases.show', purchase.id)">
                                        {{ purchase.status === 'draft' ? 'Open' : 'View' }}
                                    </Button>
                                    <Button v-if="purchase.status === 'draft' && permissions.edit" variant="ghost" size="xs" :href="route('purchases.edit', purchase.id)">Edit</Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-else
                :icon="Clock3"
                title="No purchases in this period"
                description="Adjust the date range or create a new purchase order to get started."
            >
                <template v-if="permissions.create" #action>
                    <Button size="sm" :href="route('purchases.create')">New purchase</Button>
                </template>
            </EmptyState>

            <Pagination :paginator="purchases" />
        </Card>
    </AppLayout>
</template>
