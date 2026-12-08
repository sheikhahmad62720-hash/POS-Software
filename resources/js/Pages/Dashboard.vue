<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import Card from '@/Components/ui/Card.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useAuth, useFormat } from '@/lib/format';
import {
    AlertTriangle,
    ArrowRight,
    Banknote,
    CalendarClock,
    CreditCard,
    LayoutGrid,
    Package,
    PackageSearch,
    ReceiptText,
    ScanBarcode,
    ShoppingCart,
    Sparkles,
    TrendingDown,
    TrendingUp,
    Truck,
    Users,
    Wallet,
} from 'lucide-vue-next';

const props = defineProps({
    mode: { type: String, required: true },
    shift: { type: Object, default: null },
    summary: { type: Object, default: null },
    counts: { type: Object, default: () => ({}) },
    today: { type: Object, default: null },
    lowStockProducts: { type: Array, default: () => [] },
    expiringProducts: { type: Array, default: () => [] },
    recentSales: { type: Array, default: () => [] },
    topProducts: { type: Array, default: () => [] },
    chart: { type: Array, default: () => [] },
    paymentBreakdown: { type: Array, default: () => [] },
});

const { can, user, isSuperAdmin } = useAuth();
const { money, date, dateTime, number } = useFormat();

const greeting = computed(() => {
    const hour = new Date().getHours();
    if (hour < 12) return 'Good morning';
    if (hour < 17) return 'Good afternoon';
    return 'Good evening';
});

const firstName = computed(() => (user.value?.name || '').split(' ')[0]);

const chartMax = computed(() => Math.max(1, ...props.chart.map((d) => Number(d.total))));
const chartPoints = computed(() => {
    const data = props.chart;
    if (data.length === 0) return '';
    return data
        .map((point, index) => {
            const x = data.length === 1 ? 300 : (index / (data.length - 1)) * 600;
            const y = 190 - (Number(point.total) / chartMax.value) * 160;
            return `${x},${y}`;
        })
        .join(' ');
});
const chartArea = computed(() => {
    if (!chartPoints.value) return '';
    return `M0,200 L${chartPoints.value.replaceAll(' ', ' L')} L600,200 Z`;
});

const paymentTotal = computed(() => props.paymentBreakdown.reduce((sum, row) => sum + Number(row.total), 0));

const quickActions = computed(() =>
    [
        { label: 'New Sale', href: route('pos.index'), icon: ScanBarcode, permission: 'pos.access', primary: true },
        { label: 'Add Product', href: route('products.create'), icon: Package, permission: 'products.create' },
        { label: 'New Purchase', href: route('purchases.create'), icon: Truck, permission: 'purchases.create' },
        { label: 'Adjust Stock', href: route('inventory.adjust'), icon: PackageSearch, permission: 'inventory.adjust' },
        { label: 'Add Expense', href: route('expenses.index', { action: 'create' }), icon: Wallet, permission: 'expenses.manage' },
        { label: 'Reports', href: route('reports.index'), icon: TrendingUp, permission: 'reports.view' },
    ].filter((action) => can(action.permission)),
);
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout>
        <PageHeader
            :title="`${greeting}, ${firstName}`"
            :subtitle="mode === 'cashier' ? 'Your register at a glance — open a shift and start billing.' : 'Live operational pulse of your mart, calculated from real transactions.'"
        >
            <template #actions>
                <Badge v-if="shift" variant="success" dot>Shift open since {{ dateTime(shift.opened_at) }}</Badge>
                <Badge v-else variant="warning" dot>No open shift</Badge>
                <Button v-if="can('pos.access')" :href="route('pos.index')" size="sm">
                    <template #icon><ScanBarcode class="h-4 w-4" /></template>
                    Open POS
                </Button>
            </template>
        </PageHeader>

        <!-- Cashier dashboard -->
        <template v-if="mode === 'cashier'">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard label="My sales today" :value="money(today?.sales)" :icon="Banknote" accent="brand" />
                <StatCard label="Transactions" :value="number(today?.transactions, 0)" :icon="ReceiptText" accent="sky" />
                <StatCard label="My refunds today" :value="money(today?.returns)" :icon="TrendingDown" accent="rose" />
                <StatCard label="Credit due today" :value="money(today?.due)" :icon="CreditCard" accent="amber" />
            </div>

            <div class="mt-5 grid gap-5 xl:grid-cols-3">
                <Card title="Current cash shift" class="xl:col-span-2">
                    <template #actions>
                        <Button v-if="shift" :href="route('shifts.index')" variant="secondary" size="sm">Manage shift</Button>
                        <Button v-else-if="can('shifts.open')" :href="route('shifts.index')" size="sm">Open shift</Button>
                    </template>

                    <div v-if="shift" class="space-y-5">
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="rounded-xl border border-line bg-surface-muted/60 p-4">
                                <p class="text-xs text-ink-muted">Opening cash</p>
                                <p class="mt-1.5 font-display text-lg font-bold text-ink">{{ money(shift.opening_cash) }}</p>
                            </div>
                            <div class="rounded-xl border border-line bg-surface-muted/60 p-4">
                                <p class="text-xs text-ink-muted">Expected cash</p>
                                <p class="mt-1.5 font-display text-lg font-bold text-ink">{{ money(shift.expected_cash) }}</p>
                            </div>
                            <div class="rounded-xl border border-line bg-surface-muted/60 p-4">
                                <p class="text-xs text-ink-muted">Sales this shift</p>
                                <p class="mt-1.5 font-display text-lg font-bold text-ink">{{ money(shift.total_sales) }}</p>
                            </div>
                        </div>
                        <div class="flex items-center justify-between rounded-xl border border-brand-200 bg-brand-50 px-4 py-3 dark:border-brand-500/20 dark:bg-brand-500/10">
                            <p class="flex items-center gap-2 text-sm font-medium text-brand-800 dark:text-brand-200">
                                <Sparkles class="h-4 w-4" /> Your register is ready for the next sale.
                            </p>
                            <Button v-if="can('pos.access')" :href="route('pos.index')" size="sm">Start billing</Button>
                        </div>
                    </div>
                    <EmptyState
                        v-else
                        :icon="ScanBarcode"
                        title="No open cash shift"
                        description="Open a shift with your opening cash amount to start recording cash sales accurately."
                    >
                        <template #action>
                            <Button v-if="can('shifts.open')" :href="route('shifts.index')" size="sm">Open a shift</Button>
                        </template>
                    </EmptyState>
                </Card>

                <Card title="My recent transactions">
                    <div v-if="recentSales.length" class="divide-y divide-line">
                        <Link
                            v-for="sale in recentSales"
                            :key="sale.id"
                            :href="route('sales.show', sale.id)"
                            class="flex items-center justify-between gap-3 py-3 transition hover:opacity-80"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-ink">{{ sale.invoice_no }}</p>
                                <p class="text-xs text-ink-muted">{{ dateTime(sale.sale_date) }}</p>
                            </div>
                            <span class="text-sm font-semibold text-ink">{{ money(sale.total) }}</span>
                        </Link>
                    </div>
                    <EmptyState v-else :icon="ReceiptText" title="No sales yet" description="Your completed sales will appear here." />
                </Card>
            </div>
        </template>

        <!-- Admin / manager dashboard -->
        <template v-else>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <StatCard v-if="summary" label="Today's sales" :value="money(summary.sales)" :icon="Banknote" accent="brand" :hint="`${summary.transactions} transactions`" />
                <StatCard v-if="summary && summary.purchases !== null" label="Today's purchases" :value="money(summary.purchases)" :icon="Truck" accent="sky" />
                <StatCard v-if="summary && summary.gross_profit !== null" label="Gross profit" :value="money(summary.gross_profit)" :icon="TrendingUp" accent="violet" hint="Net sales − COGS" />
                <StatCard v-if="summary && summary.expenses !== null" label="Today's expenses" :value="money(summary.expenses)" :icon="Wallet" accent="amber" />
                <StatCard v-if="summary && summary.net_profit !== null" label="Net profit" :value="money(summary.net_profit)" :icon="Sparkles" accent="slate" hint="Gross profit − expenses" />
            </div>

            <div class="mt-5 grid gap-5 xl:grid-cols-3">
                <Card class="xl:col-span-2" title="Sales trend" description="Last 14 days of completed sales">
                    <template #actions>
                        <Badge variant="brand">{{ chart.reduce((sum, row) => sum + Number(row.transactions), 0) }} transactions</Badge>
                    </template>
                    <div v-if="chart.length" class="pt-1">
                        <div class="mb-2 flex items-baseline justify-between">
                            <p class="font-display text-2xl font-bold text-ink">{{ money(chart.reduce((sum, row) => sum + Number(row.total), 0)) }}</p>
                            <p class="text-xs text-ink-muted">14-day total</p>
                        </div>
                        <svg viewBox="0 0 600 200" class="h-48 w-full overflow-visible" preserveAspectRatio="none" role="img" aria-label="Sales trend chart">
                            <defs>
                                <linearGradient id="salesArea" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#10b981" stop-opacity="0.28" />
                                    <stop offset="100%" stop-color="#10b981" stop-opacity="0" />
                                </linearGradient>
                            </defs>
                            <line v-for="i in 4" :key="i" x1="0" :y1="i * 40" x2="600" :y2="i * 40" stroke="currentColor" class="text-line" stroke-width="1" stroke-dasharray="4 4" />
                            <path :d="chartArea" fill="url(#salesArea)" />
                            <polyline :points="chartPoints" fill="none" stroke="#059669" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                            <circle
                                v-for="(point, index) in chart"
                                :key="point.date"
                                :cx="chart.length === 1 ? 300 : (index / (chart.length - 1)) * 600"
                                :cy="190 - (Number(point.total) / chartMax) * 160"
                                r="3.5"
                                fill="#ffffff"
                                stroke="#059669"
                                stroke-width="2"
                            >
                                <title>{{ point.label }}: {{ money(point.total) }}</title>
                            </circle>
                        </svg>
                        <div class="mt-2 flex justify-between text-[10px] text-ink-soft">
                            <span>{{ chart[0]?.label }}</span>
                            <span>{{ chart[Math.floor(chart.length / 2)]?.label }}</span>
                            <span>{{ chart[chart.length - 1]?.label }}</span>
                        </div>
                    </div>
                    <EmptyState v-else :icon="TrendingUp" title="No sales in this period" description="Completed sales will generate a live trend chart." />
                </Card>

                <Card title="Payment methods" description="Last 30 days">
                    <div v-if="paymentBreakdown.length" class="space-y-4">
                        <div v-for="row in paymentBreakdown" :key="row.name">
                            <div class="mb-1 flex items-center justify-between text-sm">
                                <span class="flex items-center gap-2 font-medium text-ink">
                                    <Banknote v-if="row.type === 'cash'" class="h-4 w-4 text-brand-500" />
                                    <CreditCard v-else class="h-4 w-4 text-sky-500" />
                                    {{ row.name }}
                                </span>
                                <span class="font-semibold text-ink">{{ money(row.total) }}</span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-surface-muted">
                                <div class="h-full rounded-full bg-brand-500" :style="{ width: `${paymentTotal ? (row.total / paymentTotal) * 100 : 0}%` }" />
                            </div>
                            <p class="mt-1 text-[11px] text-ink-muted">{{ row.transactions }} transactions</p>
                        </div>
                    </div>
                    <EmptyState v-else :icon="CreditCard" title="No payments yet" description="Payment method totals will appear here." />
                </Card>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard v-if="counts.products !== null" label="Active products" :value="number(counts.active_products, 0)" :icon="Package" accent="brand" :hint="`${number(counts.products, 0)} total products`" />
                <StatCard v-if="counts.customers !== null" label="Customers" :value="number(counts.customers, 0)" :icon="Users" accent="sky" />
                <StatCard v-if="counts.suppliers !== null" label="Suppliers" :value="number(counts.suppliers, 0)" :icon="Truck" accent="violet" />
                <StatCard v-if="counts.low_stock !== null" label="Low stock" :value="number(counts.low_stock, 0)" :icon="AlertTriangle" accent="amber" :hint="`${number(counts.out_of_stock, 0)} out of stock`" />
            </div>

            <div class="mt-5 grid gap-5 xl:grid-cols-3">
                <Card title="Recent sales" description="Latest completed bills" class="xl:col-span-2">
                    <template #actions>
                        <Button v-if="can('sales.view')" :href="route('sales.index')" variant="ghost" size="sm">
                            View all <ArrowRight class="h-3.5 w-3.5" />
                        </Button>
                    </template>
                    <div v-if="recentSales.length" class="table-wrap -mx-5 -my-5">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Invoice</th>
                                    <th>Customer</th>
                                    <th>Cashier</th>
                                    <th>Status</th>
                                    <th class="text-right">Total</th>
                                    <th class="text-right">Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="sale in recentSales" :key="sale.id">
                                    <td>
                                        <Link :href="route('sales.show', sale.id)" class="font-semibold text-brand-700 hover:underline dark:text-brand-400">{{ sale.invoice_no }}</Link>
                                    </td>
                                    <td class="text-ink-muted">{{ sale.customer }}</td>
                                    <td class="text-ink-muted">{{ sale.cashier }}</td>
                                    <td>
                                        <Badge :variant="sale.status === 'completed' ? 'success' : 'danger'" dot>{{ sale.status }}</Badge>
                                    </td>
                                    <td class="text-right font-semibold">{{ money(sale.total) }}</td>
                                    <td class="text-right text-xs text-ink-muted">{{ dateTime(sale.sale_date) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <EmptyState v-else :icon="ReceiptText" title="No sales yet" description="Your first sale will appear here with full details." />
                </Card>

                <Card title="Top selling products" description="Last 30 days by quantity">
                    <div v-if="topProducts.length" class="space-y-3">
                        <div v-for="(product, index) in topProducts" :key="product.product_id || index" class="flex items-center gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-surface-muted text-xs font-bold text-ink-muted">{{ index + 1 }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-ink">{{ product.name }}</p>
                                <p class="text-[11px] text-ink-muted">{{ number(product.quantity, 2) }} sold · {{ money(product.revenue) }}</p>
                            </div>
                        </div>
                    </div>
                    <EmptyState v-else :icon="ShoppingCart" title="No product sales yet" description="Top sellers are ranked from completed sale lines." />
                </Card>
            </div>

            <div class="mt-5 grid gap-5 lg:grid-cols-2">
                <Card title="Low stock alerts" description="Products at or below minimum level">
                    <template #actions>
                        <Button v-if="can('inventory.view')" :href="route('inventory.index', { filter: 'low' })" variant="ghost" size="sm">Inventory</Button>
                    </template>
                    <div v-if="lowStockProducts.length" class="divide-y divide-line">
                        <Link
                            v-for="product in lowStockProducts"
                            :key="product.id"
                            :href="can('products.view') ? route('products.show', product.id) : route('inventory.index')"
                            class="flex items-center justify-between gap-3 py-3"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-ink">{{ product.name }}</p>
                                <p class="text-[11px] text-ink-muted">{{ product.sku }} · minimum {{ number(product.min_stock, 2) }}</p>
                            </div>
                            <Badge :variant="product.stock <= 0 ? 'danger' : 'warning'">{{ number(product.stock, 2) }} {{ product.unit }}</Badge>
                        </Link>
                    </div>
                    <EmptyState v-else :icon="Package" title="Stock levels are healthy" description="No products are currently below their minimum level." />
                </Card>

                <Card title="Expiring soon" :description="`Products expiring within the alert window`">
                    <template #actions>
                        <Button v-if="can('inventory.view')" :href="route('inventory.index', { filter: 'expiring' })" variant="ghost" size="sm">View stock</Button>
                    </template>
                    <div v-if="expiringProducts.length" class="divide-y divide-line">
                        <Link
                            v-for="product in expiringProducts"
                            :key="product.id"
                            :href="can('products.view') ? route('products.show', product.id) : route('inventory.index')"
                            class="flex items-center justify-between gap-3 py-3"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-ink">{{ product.name }}</p>
                                <p class="text-[11px] text-ink-muted">{{ number(product.stock, 2) }} in stock</p>
                            </div>
                            <Badge variant="warning"><CalendarClock class="h-3 w-3" /> {{ date(product.expiry_date) }}</Badge>
                        </Link>
                    </div>
                    <EmptyState v-else :icon="CalendarClock" title="Nothing expiring soon" description="Products with expiry dates will surface here in time." />
                </Card>
            </div>

            <Card v-if="quickActions.length" class="mt-5" title="Quick actions" description="Shortcuts based on your permissions">
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-for="action in quickActions"
                        :key="action.label"
                        :href="action.href"
                        :variant="action.primary ? 'primary' : 'secondary'"
                        size="sm"
                    >
                        <template #icon><component :is="action.icon" class="h-4 w-4" /></template>
                        {{ action.label }}
                    </Button>
                </div>
            </Card>
        </template>
    </AppLayout>
</template>
