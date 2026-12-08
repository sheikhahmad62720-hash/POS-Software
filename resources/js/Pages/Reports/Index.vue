<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useFormat } from '@/lib/format';
import {
    ArrowDownToLine,
    BarChart3,
    CalendarRange,
    CreditCard,
    Package,
    ReceiptText,
    RotateCcw,
    TrendingUp,
    Truck,
    Users,
    Wallet,
} from 'lucide-vue-next';

const props = defineProps({
    period: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    chart: { type: Array, default: () => [] },
    topProducts: { type: Array, default: () => [] },
    byProduct: { type: Array, default: () => [] },
    byCategory: { type: Array, default: () => [] },
    byCashier: { type: Array, default: () => [] },
    payments: { type: Array, default: () => [] },
    purchases: { type: Object, default: () => ({}) },
    inventory: { type: Object, default: () => ({}) },
    expensesByCategory: { type: Array, default: () => [] },
    cashiers: { type: Array, default: () => [] },
    permissions: { type: Object, default: () => ({}) },
});

const { money, number } = useFormat();

const filters = reactive({
    from: props.period.from,
    to: props.period.to,
    cashier: props.filters.cashier || '',
});

function applyFilters() {
    router.get(
        route('reports.index'),
        {
            from: filters.from || undefined,
            to: filters.to || undefined,
            cashier: filters.cashier || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function setRange(range) {
    const today = new Date();
    const toIso = (value) => value.toISOString().slice(0, 10);

    if (range === 'today') {
        filters.from = toIso(today);
        filters.to = toIso(today);
    } else if (range === 'week') {
        const start = new Date(today);
        start.setDate(start.getDate() - 6);
        filters.from = toIso(start);
        filters.to = toIso(today);
    } else if (range === 'month') {
        filters.from = toIso(new Date(today.getFullYear(), today.getMonth(), 1));
        filters.to = toIso(today);
    } else if (range === 'last-month') {
        const start = new Date(today.getFullYear(), today.getMonth() - 1, 1);
        const end = new Date(today.getFullYear(), today.getMonth(), 0);
        filters.from = toIso(start);
        filters.to = toIso(end);
    }

    applyFilters();
}

const activeTab = ref('overview');
const tabs = computed(() =>
    [
        { key: 'overview', label: 'Overview', icon: BarChart3 },
        { key: 'products', label: 'Products', icon: Package },
        { key: 'cashiers', label: 'Cashiers', icon: Users },
        { key: 'payments', label: 'Payments', icon: CreditCard },
        { key: 'purchases', label: 'Purchases & stock', icon: Truck },
        { key: 'expenses', label: 'Expenses', icon: Wallet, show: props.permissions.expenses },
    ].filter((tab) => tab.show !== false),
);

const chartMax = computed(() => Math.max(1, ...props.chart.map((day) => Number(day.total) || 0)));
const barHeight = (value) => `${Math.max(2, (Number(value) / chartMax.value) * 100)}%`;
const chartTotal = computed(() => props.chart.reduce((sum, day) => sum + Number(day.total), 0));
const categoryMax = computed(() => Math.max(1, ...props.byCategory.map((row) => Number(row.revenue) || 0)));
const categoryWidth = (value) => `${Math.max(2, (Number(value) / categoryMax.value) * 100)}%`;

const exportType = ref('sales');
const exportTypes = computed(() =>
    [
        { value: 'sales', label: 'Daily sales' },
        { value: 'products', label: 'Product sales' },
        { value: 'payments', label: 'Payment breakdown' },
        { value: 'purchases', label: 'Purchases summary' },
        { value: 'inventory', label: 'Inventory valuation' },
        { value: 'cashiers', label: 'Cashier sales' },
        { value: 'expenses', label: 'Expense register', show: props.permissions.expenses },
    ].filter((type) => type.show !== false),
);

const exportUrl = computed(() =>
    route('reports.export', {
        type: exportType.value,
        from: filters.from,
        to: filters.to,
        cashier: filters.cashier || undefined,
    }),
);

const topMax = computed(() => Math.max(1, ...props.topProducts.map((row) => Number(row.quantity) || 0)));
const topWidth = (value) => `${Math.max(2, (Number(value) / topMax.value) * 100)}%`;
</script>

<template>
    <Head title="Reports" />
    <AppLayout>
        <PageHeader title="Reports" subtitle="Real-time sales, profit, stock and expense analytics for the selected period.">
            <template #actions>
                <div v-if="permissions.export" class="flex items-center gap-2">
                    <select v-model="exportType" class="field w-auto" aria-label="Export report type">
                        <option v-for="type in exportTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                    </select>
                    <Button variant="secondary" size="sm" :href="exportUrl">
                        <template #icon><ArrowDownToLine class="h-4 w-4" /></template>
                        Export CSV
                    </Button>
                </div>
            </template>
        </PageHeader>

        <Card class="mb-5">
            <form class="space-y-3" @submit.prevent="applyFilters">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label class="field-label" for="report-from">From</label>
                        <input id="report-from" v-model="filters.from" type="date" class="field" />
                    </div>
                    <div>
                        <label class="field-label" for="report-to">To</label>
                        <input id="report-to" v-model="filters.to" type="date" class="field" />
                    </div>
                    <div>
                        <label class="field-label" for="report-cashier">Cashier</label>
                        <select id="report-cashier" v-model="filters.cashier" class="field">
                            <option value="">All cashiers</option>
                            <option v-for="cashier in cashiers" :key="cashier.id" :value="cashier.id">{{ cashier.name }}</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <Button type="submit" class="w-full">
                            <template #icon><CalendarRange class="h-4 w-4" /></template>
                            Apply period
                        </Button>
                    </div>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" class="rounded-lg border border-line px-2.5 py-1 text-xs font-medium text-ink-muted transition hover:bg-surface-muted hover:text-ink" @click="setRange('today')">Today</button>
                    <button type="button" class="rounded-lg border border-line px-2.5 py-1 text-xs font-medium text-ink-muted transition hover:bg-surface-muted hover:text-ink" @click="setRange('week')">Last 7 days</button>
                    <button type="button" class="rounded-lg border border-line px-2.5 py-1 text-xs font-medium text-ink-muted transition hover:bg-surface-muted hover:text-ink" @click="setRange('month')">This month</button>
                    <button type="button" class="rounded-lg border border-line px-2.5 py-1 text-xs font-medium text-ink-muted transition hover:bg-surface-muted hover:text-ink" @click="setRange('last-month')">Last month</button>
                </div>
            </form>
        </Card>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Gross sales</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(summary.gross_sales) }}</p>
                <p class="mt-1 text-xs text-ink-muted">{{ summary.transactions || 0 }} transactions</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Net revenue (ex-tax)</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(summary.net_sales) }}</p>
                <p class="mt-1 text-xs text-ink-muted">Tax {{ money(summary.tax) }} · Refunds {{ money(summary.refunds) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Discounts</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(summary.discounts) }}</p>
                <p class="mt-1 text-xs text-ink-muted">{{ summary.return_transactions || 0 }} returns</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Average sale</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">
                    {{ money(summary.transactions ? summary.gross_sales / summary.transactions : 0) }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">Per completed transaction</p>
            </div>
        </div>

        <div v-if="permissions.profit" class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Cost of goods sold</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(summary.cogs) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Gross profit</p>
                <p class="mt-2 font-display text-2xl font-bold text-emerald-600 dark:text-emerald-400">{{ money(summary.gross_profit) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Expenses</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ summary.expenses === null ? 'Restricted' : money(summary.expenses) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Net profit</p>
                <p class="mt-2 font-display text-2xl font-bold" :class="Number(summary.net_profit) >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">
                    {{ summary.net_profit === null ? 'Restricted' : money(summary.net_profit) }}
                </p>
            </div>
        </div>

        <div class="mt-5 grid gap-5 xl:grid-cols-3">
            <Card class="xl:col-span-2" title="Daily sales" :description="`Total ${money(chartTotal)} across ${chart.length} day(s).`">
                <div v-if="chart.length" class="overflow-x-auto scrollbar-slim">
                    <div class="flex h-56 min-w-full items-end gap-1.5">
                        <div
                            v-for="day in chart"
                            :key="day.date"
                            class="group flex min-w-[28px] flex-1 flex-col items-center justify-end gap-1"
                            :title="`${day.label}: ${money(day.total)} · ${day.transactions} sales`"
                        >
                            <span class="text-[10px] font-semibold text-ink-muted opacity-0 transition group-hover:opacity-100">{{ number(day.total, 0) }}</span>
                            <div class="w-full rounded-t bg-brand-500/80 transition group-hover:bg-brand-600" :style="{ height: barHeight(day.total) }" />
                            <span class="mt-1 whitespace-nowrap text-[10px] text-ink-soft">{{ day.label }}</span>
                        </div>
                    </div>
                </div>
                <EmptyState v-else :icon="BarChart3" title="No sales in this period" description="Try a different date range." />
            </Card>

            <Card :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <TrendingUp class="h-4 w-4 text-ink-muted" /> Top products
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">By quantity sold.</p>
                    </div>
                </template>
                <div v-if="topProducts.length" class="divide-y divide-line">
                    <div v-for="(product, index) in topProducts" :key="product.product_id" class="px-4 py-3">
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate text-sm font-medium text-ink"><span class="text-ink-soft">{{ index + 1 }}.</span> {{ product.name }}</p>
                            <p class="shrink-0 text-xs font-semibold text-ink">{{ number(product.quantity, 2) }}</p>
                        </div>
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-surface-muted">
                            <div class="h-full rounded-full bg-brand-500" :style="{ width: topWidth(product.quantity) }" />
                        </div>
                        <p class="mt-1 text-xs text-ink-muted">{{ money(product.revenue) }} revenue</p>
                    </div>
                </div>
                <EmptyState v-else :icon="Package" title="No product sales" description="Product rankings will appear after sales." />
            </Card>
        </div>

        <div class="mt-5 flex flex-wrap gap-1 border-b border-line">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                class="flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-semibold transition"
                :class="activeTab === tab.key ? 'border-brand-600 text-brand-700 dark:text-brand-400' : 'border-transparent text-ink-muted hover:text-ink'"
                @click="activeTab = tab.key"
            >
                <component :is="tab.icon" class="h-4 w-4" /> {{ tab.label }}
            </button>
        </div>

        <div class="mt-5">
            <div v-if="activeTab === 'overview'" class="grid gap-5 xl:grid-cols-2">
                <Card title="Sales by category">
                    <div v-if="byCategory.length" class="space-y-3">
                        <div v-for="row in byCategory" :key="row.category">
                            <div class="flex items-center justify-between text-sm">
                                <span class="font-medium text-ink">{{ row.category }}</span>
                                <span class="text-ink-muted">{{ number(row.quantity, 2) }} units · <span class="font-semibold text-ink">{{ money(row.revenue) }}</span></span>
                            </div>
                            <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-surface-muted">
                                <div class="h-full rounded-full bg-sky-500" :style="{ width: categoryWidth(row.revenue) }" />
                            </div>
                        </div>
                    </div>
                    <EmptyState v-else :icon="Package" title="No category sales" description="Category performance will appear here." />
                </Card>

                <Card title="Payment mix">
                    <div v-if="payments.length" class="space-y-3">
                        <div v-for="row in payments" :key="row.name" class="flex items-center justify-between gap-3 rounded-xl border border-line px-3 py-2.5 text-sm">
                            <div>
                                <p class="font-medium text-ink">{{ row.name }}</p>
                                <p class="text-xs text-ink-muted">{{ row.transactions }} transactions · {{ row.type }}</p>
                            </div>
                            <p class="font-semibold text-ink">{{ money(row.total) }}</p>
                        </div>
                    </div>
                    <EmptyState v-else :icon="CreditCard" title="No payments" description="Payment breakdown will appear after sales." />
                </Card>
            </div>

            <Card v-else-if="activeTab === 'products'" title="Product sales detail" :padded="false">
                <div v-if="byProduct.length" class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Category</th>
                                <th class="text-right">Qty</th>
                                <th class="text-right">Discount</th>
                                <th class="text-right">Revenue</th>
                                <template v-if="permissions.profit">
                                    <th class="text-right">COGS</th>
                                    <th class="text-right">Profit</th>
                                </template>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in byProduct" :key="row.product_id">
                                <td class="font-medium text-ink">{{ row.product }}</td>
                                <td class="text-ink-muted">{{ row.category }}</td>
                                <td class="text-right">{{ number(row.quantity, 3) }}</td>
                                <td class="text-right text-ink-muted">{{ money(row.discount) }}</td>
                                <td class="text-right font-semibold">{{ money(row.revenue) }}</td>
                                <template v-if="permissions.profit">
                                    <td class="text-right text-ink-muted">{{ money(row.cogs) }}</td>
                                    <td class="text-right font-semibold" :class="row.profit >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">{{ money(row.profit) }}</td>
                                </template>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="Package" title="No product sales" description="Product sales will appear here." />
            </Card>

            <Card v-else-if="activeTab === 'cashiers'" title="Sales by cashier" :padded="false">
                <div v-if="byCashier.length" class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Cashier</th>
                                <th class="text-right">Transactions</th>
                                <th class="text-right">Gross</th>
                                <th class="text-right">Net (ex-tax)</th>
                                <th class="text-right">Average</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in byCashier" :key="row.cashier">
                                <td class="font-medium text-ink">{{ row.cashier }}</td>
                                <td class="text-right">{{ row.transactions }}</td>
                                <td class="text-right font-semibold">{{ money(row.total) }}</td>
                                <td class="text-right text-ink-muted">{{ money(row.net) }}</td>
                                <td class="text-right text-ink-muted">{{ money(row.transactions ? row.total / row.transactions : 0) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="Users" title="No cashier sales" description="Cashier performance will appear here." />
            </Card>

            <Card v-else-if="activeTab === 'payments'" title="Payment breakdown" :padded="false">
                <div v-if="payments.length" class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Method</th>
                                <th>Type</th>
                                <th class="text-right">Transactions</th>
                                <th class="text-right">Collected</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in payments" :key="row.name">
                                <td class="font-medium text-ink">{{ row.name }}</td>
                                <td><Badge variant="info">{{ row.type }}</Badge></td>
                                <td class="text-right">{{ row.transactions }}</td>
                                <td class="text-right font-semibold">{{ money(row.total) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="CreditCard" title="No payments" description="Payment breakdown will appear after sales." />
            </Card>

            <div v-else-if="activeTab === 'purchases'" class="grid gap-5 xl:grid-cols-2">
                <Card title="Purchases summary">
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex items-center justify-between"><dt class="text-ink-muted">Purchase orders</dt><dd class="font-semibold text-ink">{{ purchases.orders || 0 }}</dd></div>
                        <div class="flex items-center justify-between"><dt class="text-ink-muted">Purchase value</dt><dd class="font-semibold text-ink">{{ money(purchases.total) }}</dd></div>
                        <div class="flex items-center justify-between"><dt class="text-ink-muted">Paid</dt><dd class="font-semibold text-ink">{{ money(purchases.paid) }}</dd></div>
                        <div class="flex items-center justify-between"><dt class="text-ink-muted">Due</dt><dd class="font-semibold text-amber-600 dark:text-amber-400">{{ money(purchases.due) }}</dd></div>
                        <div class="flex items-center justify-between border-t border-line pt-2.5"><dt class="text-ink-muted">Returns (count)</dt><dd class="font-semibold text-ink">{{ purchases.return_count || 0 }}</dd></div>
                        <div class="flex items-center justify-between"><dt class="text-ink-muted">Return value</dt><dd class="font-semibold text-ink">{{ money(purchases.return_total) }}</dd></div>
                    </dl>
                </Card>

                <Card title="Inventory valuation">
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex items-center justify-between"><dt class="text-ink-muted">Products</dt><dd class="font-semibold text-ink">{{ inventory.products || 0 }}</dd></div>
                        <div class="flex items-center justify-between"><dt class="text-ink-muted">Units on hand</dt><dd class="font-semibold text-ink">{{ number(inventory.units, 3) }}</dd></div>
                        <div class="flex items-center justify-between"><dt class="text-ink-muted">Cost value</dt><dd class="font-semibold text-ink">{{ money(inventory.cost_value) }}</dd></div>
                        <div class="flex items-center justify-between"><dt class="text-ink-muted">Retail value</dt><dd class="font-semibold text-ink">{{ money(inventory.retail_value) }}</dd></div>
                        <div class="flex items-center justify-between border-t border-line pt-2.5">
                            <dt class="text-ink-muted">Potential margin</dt>
                            <dd class="font-semibold text-emerald-600 dark:text-emerald-400">{{ money((inventory.retail_value || 0) - (inventory.cost_value || 0)) }}</dd>
                        </div>
                    </dl>
                </Card>
            </div>

            <Card v-else-if="activeTab === 'expenses'" title="Expenses by category" :padded="false">
                <div v-if="expensesByCategory.length" class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th class="text-right">Entries</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in expensesByCategory" :key="row.category">
                                <td class="font-medium text-ink">{{ row.category }}</td>
                                <td class="text-right">{{ row.count }}</td>
                                <td class="text-right font-semibold">{{ money(row.total) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="Wallet" title="No expenses" description="Expenses recorded in this period will appear here." />
            </Card>
        </div>
    </AppLayout>
</template>
