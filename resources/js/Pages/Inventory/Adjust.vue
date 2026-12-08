<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import Input from '@/Components/ui/Input.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useFormat } from '@/lib/format';
import { ArrowLeft, Check, ClipboardList, History, PackageSearch, Search, SlidersHorizontal } from 'lucide-vue-next';

const props = defineProps({
    products: { type: Array, default: () => [] },
    selectedProductId: { type: Number, default: null },
    recent: { type: Array, default: () => [] },
});

const { number, dateTime } = useFormat();

const form = useForm({
    product_id: props.selectedProductId || '',
    type: 'increase',
    quantity: '',
    reason: '',
});

const selected = computed(() => props.products.find((product) => Number(product.id) === Number(form.product_id)) || null);

const query = ref('');
const listOpen = ref(false);
const filtered = computed(() => {
    const term = query.value.trim().toLowerCase();
    const list = term
        ? props.products.filter((product) =>
              [product.name, product.sku, product.barcode].filter(Boolean).some((value) => value.toLowerCase().includes(term)),
          )
        : props.products;

    return list.slice(0, 40);
});

function selectProduct(product) {
    form.product_id = product.id;
    query.value = '';
    listOpen.value = false;
    form.clearErrors('product_id');
}

const typeOptions = [
    { value: 'increase', label: 'Increase stock (stock in)' },
    { value: 'decrease', label: 'Decrease stock (stock out)' },
    { value: 'damage', label: 'Damaged goods' },
    { value: 'wastage', label: 'Wastage / expired' },
];

const projected = computed(() => {
    if (!selected.value) return null;
    const qty = Number(form.quantity || 0);
    if (!qty) return null;
    const delta = form.type === 'increase' ? qty : -qty;
    return Math.round((Number(selected.value.stock_quantity) + delta) * 1000) / 1000;
});

function submit() {
    form.post(route('inventory.adjust.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.quantity = '';
            form.reason = '';
        },
    });
}

const typeVariant = (type) => ({ increase: 'success', decrease: 'warning', damage: 'danger', wastage: 'danger' }[type] || 'neutral');
</script>

<template>
    <Head title="Adjust stock" />
    <AppLayout>
        <PageHeader
            title="Adjust stock"
            subtitle="Record stock-in, shrinkage, damage or wastage with a mandatory reason for the audit trail."
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('inventory.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    Inventory overview
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-5 lg:grid-cols-5">
            <Card class="lg:col-span-3" title="New adjustment" description="Every adjustment writes a permanent ledger entry.">
                <form class="space-y-5" @submit.prevent="submit">
                    <div class="relative">
                        <label class="field-label">Product <span class="text-rose-500">*</span></label>

                        <div v-if="selected" class="flex items-center justify-between gap-3 rounded-xl border border-brand-200 bg-brand-50/60 p-3 dark:border-brand-500/20 dark:bg-brand-500/10">
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-ink">{{ selected.name }}</p>
                                <p class="text-xs text-ink-muted">
                                    {{ selected.sku || selected.barcode || 'No SKU' }} · Current stock
                                    <span class="font-semibold text-ink">{{ number(selected.stock_quantity, 3) }}</span>
                                    <span v-if="selected.unit"> {{ selected.unit.short_name }}</span>
                                </p>
                            </div>
                            <Button variant="ghost" size="xs" @click="form.product_id = ''">Change</Button>
                        </div>

                        <template v-else>
                            <div class="relative">
                                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                                <input
                                    v-model="query"
                                    type="search"
                                    class="field pl-9"
                                    placeholder="Search products by name, SKU or barcode"
                                    aria-label="Search products"
                                    @focus="listOpen = true"
                                    @input="listOpen = true"
                                />
                            </div>
                            <div
                                v-if="listOpen"
                                class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-xl border border-line bg-surface shadow-raised scrollbar-slim"
                            >
                                <button
                                    v-for="product in filtered"
                                    :key="product.id"
                                    type="button"
                                    class="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm transition hover:bg-surface-muted"
                                    @mousedown.prevent="selectProduct(product)"
                                >
                                    <span class="min-w-0">
                                        <span class="block truncate font-medium text-ink">{{ product.name }}</span>
                                        <span class="block text-xs text-ink-muted">{{ product.sku || product.barcode || 'No SKU' }}</span>
                                    </span>
                                    <span class="shrink-0 text-xs font-semibold text-ink-muted">{{ number(product.stock_quantity, 3) }}</span>
                                </button>
                                <p v-if="!filtered.length" class="px-4 py-6 text-center text-sm text-ink-muted">No products match "{{ query }}".</p>
                            </div>
                        </template>
                        <p v-if="form.errors.product_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ form.errors.product_id }}</p>
                    </div>

                    <div>
                        <label class="field-label" for="adjust-type">Adjustment type <span class="text-rose-500">*</span></label>
                        <select id="adjust-type" v-model="form.type" class="field">
                            <option v-for="option in typeOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                        <p v-if="form.errors.type" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ form.errors.type }}</p>
                        <p v-else class="mt-1.5 text-xs text-ink-muted">
                            Decreases, damage and wastage remove stock and cannot be undone.
                        </p>
                    </div>

                    <Input
                        v-model="form.quantity"
                        type="number"
                        step="0.001"
                        min="0.001"
                        label="Quantity"
                        :error="form.errors.quantity"
                        required
                    />

                    <div v-if="selected && projected !== null" class="rounded-xl border border-line bg-surface-muted p-3 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-ink-muted">Current stock</span>
                            <span class="font-semibold text-ink">{{ number(selected.stock_quantity, 3) }}</span>
                        </div>
                        <div class="mt-1.5 flex items-center justify-between">
                            <span class="text-ink-muted">Stock after adjustment</span>
                            <span class="font-semibold" :class="projected < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">
                                {{ number(projected, 3) }}
                            </span>
                        </div>
                    </div>

                    <Textarea
                        v-model="form.reason"
                        label="Reason"
                        :error="form.errors.reason"
                        :rows="3"
                        required
                        placeholder="e.g. Stock count correction, expired milk, damaged packaging"
                    />

                    <div class="flex justify-end gap-2 border-t border-line pt-4">
                        <Button variant="secondary" :href="route('inventory.index')">Cancel</Button>
                        <Button type="submit" :loading="form.processing" :disabled="!form.product_id">
                            <template #icon><Check class="h-4 w-4" /></template>
                            Record adjustment
                        </Button>
                    </div>
                </form>
            </Card>

            <Card class="lg:col-span-2" :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <History class="h-4 w-4 text-ink-muted" /> Recent adjustments
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Last 15 manual stock corrections.</p>
                    </div>
                </template>

                <div v-if="recent.length" class="divide-y divide-line">
                    <div v-for="item in recent" :key="item.id" class="flex items-start justify-between gap-3 px-4 py-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-ink">{{ item.product || 'Deleted product' }}</p>
                            <p class="mt-0.5 text-xs text-ink-muted">
                                {{ number(item.previous_stock, 3) }} → {{ number(item.new_stock, 3) }} · {{ dateTime(item.created_at) }}
                            </p>
                            <p class="mt-0.5 truncate text-xs text-ink-muted">{{ item.reason || 'No reason' }}</p>
                        </div>
                        <div class="shrink-0 text-right">
                            <Badge :variant="typeVariant(item.type)">{{ item.type }}</Badge>
                            <p class="mt-1 text-xs font-semibold text-ink">{{ item.user || 'System' }}</p>
                        </div>
                    </div>
                </div>
                <EmptyState v-else :icon="ClipboardList" title="No adjustments yet" description="Manual stock corrections will be listed here." />
            </Card>
        </div>
    </AppLayout>
</template>
