<script setup>
import { reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useFormat } from '@/lib/format';
import { ArrowDownUp, ArrowLeft, Filter, PackageSearch, RotateCcw } from 'lucide-vue-next';

const props = defineProps({
    movements: { type: Object, required: true },
    products: { type: Array, default: () => [] },
    types: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});

const { number, money, dateTime } = useFormat();

const filters = reactive({
    product: props.filters.product || '',
    type: props.filters.type || '',
    from: props.filters.from || '',
    to: props.filters.to || '',
});

const typeLabels = {
    opening: 'Opening stock',
    purchase: 'Purchase received',
    purchase_return: 'Purchase return',
    sale: 'Sale',
    sale_return: 'Sale return',
    adjustment: 'Adjustment',
    damage: 'Damage',
    wastage: 'Wastage',
};

const typeVariants = {
    opening: 'info',
    purchase: 'success',
    purchase_return: 'warning',
    sale: 'brand',
    sale_return: 'warning',
    adjustment: 'info',
    damage: 'danger',
    wastage: 'danger',
};

function applyFilters() {
    router.get(
        route('inventory.movements'),
        {
            product: filters.product || undefined,
            type: filters.type || undefined,
            from: filters.from || undefined,
            to: filters.to || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function resetFilters() {
    filters.product = '';
    filters.type = '';
    filters.from = '';
    filters.to = '';
    applyFilters();
}

const label = (type) => typeLabels[type] || type;
const variant = (type) => typeVariants[type] || 'neutral';
</script>

<template>
    <Head title="Stock ledger" />
    <AppLayout>
        <PageHeader
            title="Stock ledger"
            subtitle="A full audit trail of every quantity movement, from purchases and sales to adjustments and wastage."
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('inventory.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    Inventory overview
                </Button>
            </template>
        </PageHeader>

        <Card :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-5">
                <select v-model="filters.product" class="field" aria-label="Filter product" @change="applyFilters">
                    <option value="">All products</option>
                    <option v-for="product in products" :key="product.id" :value="product.id">
                        {{ product.name }}<template v-if="product.sku"> · {{ product.sku }}</template>
                    </option>
                </select>
                <select v-model="filters.type" class="field" aria-label="Filter movement type" @change="applyFilters">
                    <option value="">All movement types</option>
                    <option v-for="type in types" :key="type" :value="type">{{ label(type) }}</option>
                </select>
                <input v-model="filters.from" type="date" class="field" aria-label="From date" @change="applyFilters" />
                <input v-model="filters.to" type="date" class="field" aria-label="To date" @change="applyFilters" />
                <Button variant="secondary" @click="resetFilters">
                    <template #icon><RotateCcw class="h-4 w-4" /></template>
                    Reset filters
                </Button>
            </div>

            <div v-if="movements.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Product</th>
                            <th>Movement</th>
                            <th class="text-right">Change</th>
                            <th class="text-right">Previous</th>
                            <th class="text-right">New stock</th>
                            <th class="text-right">Unit cost</th>
                            <th>By</th>
                            <th>Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="movement in movements.data" :key="movement.id">
                            <td class="whitespace-nowrap text-xs text-ink-muted">{{ dateTime(movement.occurred_at) }}</td>
                            <td>
                                <p class="font-semibold text-ink">{{ movement.product }}</p>
                                <p class="text-xs text-ink-muted">{{ movement.sku || 'No SKU' }}</p>
                            </td>
                            <td>
                                <Badge :variant="variant(movement.type)">{{ label(movement.type) }}</Badge>
                            </td>
                            <td class="text-right font-semibold" :class="movement.quantity >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">
                                {{ movement.quantity > 0 ? '+' : '' }}{{ number(movement.quantity, 3) }}
                            </td>
                            <td class="text-right text-ink-muted">{{ number(movement.previous_stock, 3) }}</td>
                            <td class="text-right font-semibold">{{ number(movement.new_stock, 3) }}</td>
                            <td class="text-right text-ink-muted">{{ movement.unit_cost ? money(movement.unit_cost) : '—' }}</td>
                            <td class="text-ink-muted">{{ movement.user || 'System' }}</td>
                            <td class="max-w-[14rem] truncate text-ink-muted" :title="movement.reason || ''">{{ movement.reason || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-else
                :icon="ArrowDownUp"
                title="No stock movements found"
                description="Movements appear here automatically as you receive purchases, make sales and adjust stock."
            />

            <Pagination :paginator="movements" />
        </Card>
    </AppLayout>
</template>
