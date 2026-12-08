<script setup>
import { computed, reactive, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import Select from '@/Components/ui/Select.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useDebounce, useFormat } from '@/lib/format';
import { ArrowLeft, CircleDollarSign, Info, Receipt, RotateCcw, Search } from 'lucide-vue-next';

const props = defineProps({
    sale: { type: Object, default: null },
    sales: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});

const { money, number, dateTime } = useFormat();

const search = reactive({ value: props.filters.search || '' });

function searchSales() {
    router.get(route('returns.create'), {
        search: search.value || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
}

watch(() => search.value, useDebounce(searchSales, 300));

const methodOptions = computed(() => props.paymentMethods.map((method) => ({
    value: String(method.id),
    label: method.is_cash ? `${method.name} (cash)` : method.name,
})));

const form = useForm({
    sale_id: props.sale?.id ?? null,
    refund_method_id: '',
    reason: '',
    items: (props.sale?.items ?? []).map((item) => ({
        sale_item_id: item.id,
        selected: false,
        quantity: '',
        damaged_quantity: 0,
    })),
});

const lineItem = (id) => props.sale.items.find((item) => Number(item.id) === Number(id));

function lineReturnable(row) {
    return Number(lineItem(row.sale_item_id)?.returnable_quantity || 0);
}

function onSelect(row) {
    if (row.selected && !Number(row.quantity)) {
        row.quantity = lineReturnable(row);
        row.damaged_quantity = 0;
    }

    if (!row.selected) {
        row.quantity = '';
        row.damaged_quantity = 0;
    }
}

function onQuantityChange(row) {
    const qty = Number(row.quantity || 0);

    if (Number(row.damaged_quantity || 0) > qty) {
        row.damaged_quantity = qty;
    }
}

const lineValues = (row) => {
    const item = lineItem(row.sale_item_id);
    const qty = Number(row.quantity || 0);

    if (!item || qty <= 0 || Number(item.quantity) <= 0) {
        return { net: 0, tax: 0, total: 0 };
    }

    const ratio = qty / Number(item.quantity);
    const net = Math.round(Number(item.net_amount) * ratio * 100) / 100;
    const tax = Math.round(Number(item.tax_amount) * ratio * 100) / 100;

    return { net, tax, total: Math.round((net + tax) * 100) / 100 };
};

const lineTotal = (row) => lineValues(row).total;
const lineRestock = (row) => Math.max(0, Number(row.quantity || 0) - Number(row.damaged_quantity || 0));

const selectedRows = computed(() => form.items.filter((row) => row.selected && Number(row.quantity) > 0));

const estimatedTotal = computed(() =>
    Math.round(selectedRows.value.reduce((sum, row) => sum + lineTotal(row), 0) * 100) / 100,
);

const dueReduction = computed(() =>
    Math.min(estimatedTotal.value, Number(props.sale?.due_amount || 0)),
);

const refundEstimate = computed(() =>
    Math.round((estimatedTotal.value - dueReduction.value) * 100) / 100,
);

const itemErrors = computed(() =>
    Object.entries(form.errors)
        .filter(([key]) => key === 'items' || key.startsWith('items.') || key === 'sale')
        .map(([, message]) => message),
);

function submit() {
    form.transform((data) => ({
        sale_id: props.sale.id,
        refund_method_id: refundEstimate.value > 0 ? (data.refund_method_id || null) : null,
        reason: data.reason || null,
        items: data.items
            .filter((row) => row.selected && Number(row.quantity) > 0)
            .map((row) => ({
                sale_item_id: row.sale_item_id,
                quantity: Math.round(Number(row.quantity) * 1000) / 1000,
                damaged_quantity: Math.round(Number(row.damaged_quantity || 0) * 1000) / 1000,
            })),
    })).post(route('returns.store'), { preserveScroll: true });
}
</script>

<template>
    <Head title="New sales return" />
    <AppLayout>
        <PageHeader
            title="New sales return"
            :subtitle="sale ? `Return items from ${sale.invoice_no}` : 'Find the original invoice to start a return.'"
            :breadcrumbs="[{ label: 'Sales returns', href: route('returns.index') }, { label: 'New return' }]"
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('returns.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    All returns
                </Button>
                <Button v-if="sale" variant="ghost" size="sm" :href="route('returns.create')">Change sale</Button>
            </template>
        </PageHeader>

        <template v-if="!sale">
            <Card :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <Receipt class="h-4 w-4 text-ink-muted" /> Find a completed sale
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Search by invoice number or customer name, then choose the sale to return.</p>
                    </div>
                </template>

                <div class="border-b border-line p-4">
                    <div class="relative">
                        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                        <input v-model="search.value" type="search" class="field pl-9" placeholder="Search invoice or customer" aria-label="Search completed sales" autofocus />
                    </div>
                </div>

                <div v-if="sales.length" class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th class="text-right">Total</th>
                                <th class="text-right">Due</th>
                                <th class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in sales" :key="item.id">
                                <td class="font-semibold text-ink">{{ item.invoice_no }}</td>
                                <td class="text-ink-muted">{{ item.customer }}</td>
                                <td class="text-xs text-ink-muted">{{ dateTime(item.sale_date) }}</td>
                                <td class="text-right">{{ money(item.total_amount) }}</td>
                                <td class="text-right" :class="item.due_amount > 0 ? 'font-semibold text-amber-600 dark:text-amber-400' : 'text-ink-muted'">{{ money(item.due_amount) }}</td>
                                <td class="text-right">
                                    <Button size="xs" :href="route('returns.create', { sale: item.id })">Return items</Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <EmptyState
                    v-else
                    :icon="Receipt"
                    title="No completed sales found"
                    description="Try a different invoice number or customer name. Only completed sales can be returned."
                />
            </Card>
        </template>

        <form v-else class="grid gap-5 xl:grid-cols-3" @submit.prevent="submit">
            <div class="space-y-5 xl:col-span-2">
                <Card :padded="false">
                    <template #header>
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                                    <RotateCcw class="h-4 w-4 text-ink-muted" /> Return items
                                </h2>
                                <p class="mt-0.5 text-sm text-ink-muted">Choose quantities to take back. Damaged units are returned without going back into stock.</p>
                            </div>
                            <Badge :variant="sale.due_amount > 0 ? 'warning' : 'success'">
                                {{ sale.due_amount > 0 ? `Due ${money(sale.due_amount)}` : 'Fully paid' }}
                            </Badge>
                        </div>
                    </template>

                    <div class="border-b border-line bg-surface-muted/40 px-4 py-3 text-sm">
                        <div class="grid gap-2 sm:grid-cols-3">
                            <div>
                                <p class="text-xs text-ink-muted">Invoice</p>
                                <p class="font-semibold text-ink">{{ sale.invoice_no }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-ink-muted">Customer</p>
                                <p class="font-semibold text-ink">{{ sale.customer }}</p>
                                <p v-if="sale.customer_phone" class="text-xs text-ink-muted">{{ sale.customer_phone }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-ink-muted">Sale date</p>
                                <p class="font-semibold text-ink">{{ dateTime(sale.sale_date) }}</p>
                            </div>
                        </div>
                    </div>

                    <div v-if="sale.items.length" class="divide-y divide-line">
                        <div
                            v-for="row in form.items"
                            :key="row.sale_item_id"
                            class="grid gap-3 p-4 sm:grid-cols-12 sm:items-end"
                            :class="lineReturnable(row) <= 0 ? 'opacity-60' : ''"
                        >
                            <div class="sm:col-span-5">
                                <label class="flex items-start gap-2.5">
                                    <input
                                        v-model="row.selected"
                                        type="checkbox"
                                        class="mt-1 h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500"
                                        :disabled="lineReturnable(row) <= 0"
                                        @change="onSelect(row)"
                                    />
                                    <span>
                                        <span class="block text-sm font-semibold text-ink">{{ lineItem(row.sale_item_id)?.product }}</span>
                                        <span class="block text-xs text-ink-muted">
                                            {{ lineItem(row.sale_item_id)?.sku || 'No SKU' }} · Sold
                                            {{ number(lineItem(row.sale_item_id)?.quantity, 3) }}
                                            {{ lineItem(row.sale_item_id)?.unit || '' }}
                                            @ {{ money(lineItem(row.sale_item_id)?.unit_price) }}
                                        </span>
                                        <span class="block text-xs text-ink-muted">
                                            Returnable {{ number(lineReturnable(row), 3) }}
                                            <template v-if="Number(lineItem(row.sale_item_id)?.returned_quantity || 0) > 0">
                                                · already returned {{ number(lineItem(row.sale_item_id)?.returned_quantity, 3) }}
                                            </template>
                                        </span>
                                    </span>
                                </label>
                            </div>

                            <div class="sm:col-span-3">
                                <label class="field-label">Return quantity</label>
                                <input
                                    v-model="row.quantity"
                                    type="number"
                                    step="0.001"
                                    min="0"
                                    :max="lineReturnable(row)"
                                    class="field"
                                    :disabled="!row.selected || lineReturnable(row) <= 0"
                                    aria-label="Return quantity"
                                    @input="onQuantityChange(row)"
                                />
                            </div>

                            <div class="sm:col-span-2">
                                <label class="field-label">Damaged</label>
                                <input
                                    v-model="row.damaged_quantity"
                                    type="number"
                                    step="0.001"
                                    min="0"
                                    :max="row.quantity || 0"
                                    class="field"
                                    :disabled="!row.selected"
                                    aria-label="Damaged quantity"
                                />
                                <p class="mt-1 text-xs text-ink-muted">Restock {{ number(lineRestock(row), 3) }}</p>
                            </div>

                            <div class="text-right sm:col-span-2">
                                <p class="text-xs text-ink-muted">Credit value</p>
                                <p class="font-semibold text-ink">{{ money(lineTotal(row)) }}</p>
                            </div>
                        </div>
                    </div>

                    <EmptyState v-else :icon="RotateCcw" title="No items on this sale" description="This invoice has no lines that can be returned." />
                </Card>

                <Card title="Refund details">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <Select
                            v-if="refundEstimate > 0"
                            v-model="form.refund_method_id"
                            label="Refund method"
                            :options="methodOptions"
                            :error="form.errors.refund_method_id"
                            hint="Cash refunds require an open cashier shift."
                            required
                        />
                        <div v-else class="rounded-xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-800 dark:border-brand-500/20 dark:bg-brand-500/10 dark:text-brand-200">
                            <p class="flex items-center gap-2 font-semibold"><Info class="h-4 w-4" /> No cash refund</p>
                            <p class="mt-1 text-xs leading-relaxed">The returned value is fully absorbed by the outstanding balance. The customer's due will be reduced instead.</p>
                        </div>
                        <div class="sm:col-span-2">
                            <Textarea v-model="form.reason" label="Reason" :error="form.errors.reason" :rows="3" placeholder="e.g. Wrong item, damaged packaging, customer changed mind" />
                        </div>
                    </div>
                </Card>
            </div>

            <div class="space-y-5">
                <Card title="Return summary">
                    <dl class="space-y-3 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Items selected</dt>
                            <dd class="font-semibold text-ink">{{ selectedRows.length }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Credit value</dt>
                            <dd class="font-semibold text-ink">{{ money(estimatedTotal) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Applied to due</dt>
                            <dd class="font-semibold text-amber-600 dark:text-amber-400">-{{ money(dueReduction) }}</dd>
                        </div>
                        <div class="flex items-center justify-between border-t border-line pt-3">
                            <dt class="font-semibold text-ink">Refund to customer</dt>
                            <dd class="font-display text-xl font-bold" :class="refundEstimate > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-brand-700 dark:text-brand-400'">{{ money(refundEstimate) }}</dd>
                        </div>
                    </dl>

                    <div class="mt-4 rounded-lg border border-line bg-surface-muted/60 p-3 text-xs leading-relaxed text-ink-muted">
                        Refunds never exceed the amount effectively paid. Outstanding dues on the invoice are reduced first, then the remainder is refunded using the chosen method.
                    </div>

                    <div v-if="itemErrors.length" class="mt-3 space-y-1 rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs font-medium text-rose-700 dark:border-rose-500/20 dark:bg-rose-500/10 dark:text-rose-300">
                        <p v-for="(message, index) in itemErrors" :key="index">{{ message }}</p>
                    </div>

                    <div class="mt-5 space-y-2">
                        <Button type="submit" block :loading="form.processing" :disabled="selectedRows.length === 0">
                            <template #icon><CircleDollarSign class="h-4 w-4" /></template>
                            Process return
                        </Button>
                        <Button variant="secondary" block :href="route('returns.index')">Cancel</Button>
                    </div>
                </Card>

                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-200">
                    <p class="flex items-center gap-2 font-semibold"><Info class="h-4 w-4" /> Stock and ledger</p>
                    <p class="mt-1.5 leading-relaxed">Restocked quantities are added back to inventory with the original cost. Damaged units are recorded but not returned to sellable stock. This action cannot be undone.</p>
                </div>

                <p class="text-xs text-ink-muted">
                    <Link :href="route('sales.show', sale.id)" class="font-medium text-brand-700 hover:underline dark:text-brand-400">View original sale</Link>
                    · Paid {{ money(sale.paid_amount) }} of {{ money(sale.total_amount) }}
                </p>
            </div>
        </form>
    </AppLayout>
</template>
