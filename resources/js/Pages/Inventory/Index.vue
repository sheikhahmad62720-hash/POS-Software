<script setup>
import { computed, ref, watch } from 'vue';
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
import {
    AlertTriangle,
    ArrowDownUp,
    Boxes,
    CalendarClock,
    Coins,
    PackageCheck,
    PackageSearch,
    SlidersHorizontal,
    Wallet,
} from 'lucide-vue-next';

const props = defineProps({
    products: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    stats: { type: Object, default: () => ({}) },
    canAdjust: { type: Boolean, default: false },
});

const { money, number, date } = useFormat();

const search = ref(props.filters.search || '');
const category = ref(props.filters.category || '');
const activeFilter = computed(() => props.filters.filter || '');

function applyFilters(extra = {}) {
    router.get(
        route('inventory.index'),
        {
            search: search.value || undefined,
            category: category.value || undefined,
            filter: (extra.filter ?? activeFilter.value) || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(
    search,
    useDebounce(() => applyFilters(), 300),
);

watch(category, () => applyFilters());

const filterTabs = [
    { value: '', label: 'All stock' },
    { value: 'low', label: 'Low stock' },
    { value: 'out', label: 'Out of stock' },
    { value: 'expiring', label: 'Expiring soon' },
];

function stockStatus(product) {
    if (product.stock_quantity <= 0) return { label: 'Out of stock', variant: 'danger' };
    if (product.stock_quantity <= product.min_stock_level) return { label: 'Low stock', variant: 'warning' };
    return { label: 'In stock', variant: 'success' };
}

const expiryClass = (product) => {
    if (!product.expiry_date) return 'text-ink-muted';
    const days = Math.ceil((new Date(product.expiry_date) - new Date()) / 86400000);
    if (days < 0) return 'text-rose-600 dark:text-rose-400';
    if (days <= 30) return 'text-amber-600 dark:text-amber-400';
    return 'text-ink-muted';
};
</script>

<template>
    <Head title="Inventory" />
    <AppLayout>
        <PageHeader
            title="Inventory"
            subtitle="Track live stock levels, valuation and expiry across your catalogue."
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('inventory.movements')">
                    <template #icon><ArrowDownUp class="h-4 w-4" /></template>
                    Stock ledger
                </Button>
                <Button v-if="canAdjust" size="sm" :href="route('inventory.adjust')">
                    <template #icon><SlidersHorizontal class="h-4 w-4" /></template>
                    Adjust stock
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Products tracked" :value="number(stats.products, 0)" :icon="PackageSearch" accent="brand" :hint="`${number(stats.units, 3)} total units on hand`" />
            <StatCard
                label="Stock cost value"
                :value="stats.cost_value === null ? 'Restricted' : money(stats.cost_value)"
                :icon="Coins"
                accent="sky"
                hint="At weighted cost price"
            />
            <StatCard
                label="Retail value"
                :value="stats.retail_value === null ? 'Restricted' : money(stats.retail_value)"
                :icon="Wallet"
                accent="violet"
                hint="At current selling price"
            />
            <StatCard label="Needs attention" :value="number((stats.low_stock || 0) + (stats.out_of_stock || 0), 0)" :icon="AlertTriangle" accent="rose" :hint="`${stats.low_stock || 0} low · ${stats.out_of_stock || 0} out`" />
        </div>

        <Card class="mt-5" :padded="false">
            <div class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
                <div class="relative w-full max-w-xs">
                    <PackageSearch class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input
                        v-model="search"
                        type="search"
                        class="field pl-9"
                        placeholder="Search product, SKU or barcode"
                        aria-label="Search inventory"
                    />
                </div>
                <select v-model="category" class="field w-auto min-w-[11rem]" aria-label="Filter category">
                    <option value="">All categories</option>
                    <option v-for="item in categories" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <div class="flex flex-wrap items-center gap-1" role="tablist" aria-label="Stock filter">
                    <button
                        v-for="tab in filterTabs"
                        :key="tab.value"
                        type="button"
                        role="tab"
                        :aria-selected="activeFilter === tab.value"
                        class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        :class="activeFilter === tab.value ? 'bg-brand-600 text-white shadow-sm' : 'text-ink-muted hover:bg-surface-muted hover:text-ink'"
                        @click="applyFilters({ filter: tab.value })"
                    >
                        {{ tab.label }}
                    </button>
                </div>
                <p class="ml-auto text-xs text-ink-muted">{{ products.total }} products</p>
            </div>

            <div v-if="products.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th class="text-right">On hand</th>
                            <th class="text-right">Min level</th>
                            <th v-if="stats.cost_value !== null" class="text-right">Cost value</th>
                            <th v-if="stats.cost_value !== null" class="text-right">Retail value</th>
                            <th>Expiry</th>
                            <th>Status</th>
                            <th class="text-right"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="product in products.data" :key="product.id">
                            <td>
                                <Link :href="route('products.show', product.id)" class="font-semibold text-ink hover:text-brand-700">
                                    {{ product.name }}
                                </Link>
                                <p class="text-xs text-ink-muted">{{ product.sku || product.barcode || 'No SKU' }}</p>
                            </td>
                            <td class="text-ink-muted">{{ product.category || '—' }}</td>
                            <td class="text-right font-semibold">
                                {{ number(product.stock_quantity, 3) }}
                                <span class="text-xs font-normal text-ink-muted">{{ product.unit || '' }}</span>
                            </td>
                            <td class="text-right text-ink-muted">{{ number(product.min_stock_level, 3) }}</td>
                            <td v-if="stats.cost_value !== null" class="text-right">{{ money(product.stock_value) }}</td>
                            <td v-if="stats.cost_value !== null" class="text-right text-ink-muted">{{ money(product.stock_quantity * product.selling_price) }}</td>
                            <td class="text-xs" :class="expiryClass(product)">
                                <span v-if="product.expiry_date" class="inline-flex items-center gap-1">
                                    <CalendarClock class="h-3.5 w-3.5" />
                                    {{ date(product.expiry_date) }}
                                </span>
                                <span v-else>—</span>
                            </td>
                            <td>
                                <Badge :variant="stockStatus(product).variant" dot>{{ stockStatus(product).label }}</Badge>
                            </td>
                            <td class="text-right">
                                <Button
                                    v-if="canAdjust"
                                    variant="ghost"
                                    size="xs"
                                    :href="route('inventory.adjust', { product: product.id })"
                                >
                                    Adjust
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-else
                :icon="Boxes"
                title="No products match this view"
                :description="search || category || activeFilter ? 'Try clearing your filters or searching for a different product.' : 'Add products to your catalogue to start tracking stock.'"
            />

            <Pagination :paginator="products" />
        </Card>
    </AppLayout>
</template>
