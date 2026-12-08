<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useFormat } from '@/lib/format';
import { ArrowLeft, Info, RotateCcw } from 'lucide-vue-next';

const props = defineProps({
    purchase: { type: Object, required: true },
});

const { money, number, date } = useFormat();

const form = useForm({
    reason: '',
    items: props.purchase.items.map((item) => ({
        purchase_item_id: item.id,
        selected: false,
        quantity: '',
        restock: true,
    })),
});

const itemById = (id) => props.purchase.items.find((item) => Number(item.id) === Number(id));

function onSelect(row) {
    if (row.selected && !Number(row.quantity)) {
        row.quantity = Number(itemById(row.purchase_item_id)?.returnable_quantity || 0);
    }

    if (!row.selected) {
        row.quantity = '';
    }
}

function lineReturnable(row) {
    return Number(itemById(row.purchase_item_id)?.returnable_quantity || 0);
}

function lineDiscountShare(row) {
    const item = itemById(row.purchase_item_id);
    const qty = Number(row.quantity || 0);

    if (!item || !qty || Number(item.quantity) <= 0) return 0;

    return Math.round(Number(item.discount_amount) * (qty / Number(item.quantity)) * 100) / 100;
}

function lineTotal(row) {
    const item = itemById(row.purchase_item_id);
    const qty = Number(row.quantity || 0);

    if (!item) return 0;

    return Math.round((qty * Number(item.unit_cost) - lineDiscountShare(row)) * 100) / 100;
}

const selectedRows = computed(() => form.items.filter((row) => row.selected && Number(row.quantity) > 0));
const total = computed(() => Math.round(selectedRows.value.reduce((sum, row) => sum + lineTotal(row), 0) * 100) / 100);

const itemErrors = computed(() =>
    Object.entries(form.errors).filter(([key]) => key === 'items' || key.startsWith('items.')).map(([, message]) => message),
);

function submit() {
    form.transform((data) => ({
        reason: data.reason || null,
        items: data.items
            .filter((row) => row.selected && Number(row.quantity) > 0)
            .map((row) => ({
                purchase_item_id: row.purchase_item_id,
                quantity: Math.round(Number(row.quantity) * 1000) / 1000,
                restock: !!row.restock,
            })),
    })).post(route('purchase-returns.store', props.purchase.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Return items - ${purchase.invoice_no}`" />
    <AppLayout>
        <PageHeader
            title="Return purchase items"
            :subtitle="`Purchase ${purchase.invoice_no} · ${purchase.supplier || 'Supplier'}`"
            :breadcrumbs="[
                { label: 'Purchases', href: route('purchases.index') },
                { label: purchase.invoice_no, href: route('purchases.show', purchase.id) },
                { label: 'Return items' },
            ]"
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('purchases.show', purchase.id)">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    Back to purchase
                </Button>
            </template>
        </PageHeader>

        <form class="grid gap-5 xl:grid-cols-3" @submit.prevent="submit">
            <div class="space-y-5 xl:col-span-2">
                <Card :padded="false">
                    <template #header>
                        <div>
                            <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                                <RotateCcw class="h-4 w-4 text-ink-muted" /> Returnable items
                            </h2>
                            <p class="mt-0.5 text-sm text-ink-muted">Select items and quantities to return. Returned stock is always removed from inventory.</p>
                        </div>
                    </template>

                    <div v-if="purchase.items.length" class="divide-y divide-line">
                        <div
                            v-for="row in form.items"
                            :key="row.purchase_item_id"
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
                                        <span class="block text-sm font-semibold text-ink">{{ itemById(row.purchase_item_id)?.product }}</span>
                                        <span class="block text-xs text-ink-muted">
                                            {{ itemById(row.purchase_item_id)?.sku || 'No SKU' }} · Purchased
                                            {{ number(itemById(row.purchase_item_id)?.quantity, 3) }}
                                            {{ itemById(row.purchase_item_id)?.unit || '' }}
                                        </span>
                                        <span class="block text-xs text-ink-muted">Returnable {{ number(lineReturnable(row), 3) }}</span>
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
                                />
                            </div>

                            <div class="sm:col-span-2">
                                <label class="flex items-center gap-2 text-sm text-ink">
                                    <input v-model="row.restock" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" :disabled="!row.selected" />
                                    Restock
                                </label>
                            </div>

                            <div class="text-right sm:col-span-2">
                                <p class="text-xs text-ink-muted">Line value</p>
                                <p class="font-semibold text-ink">{{ money(lineTotal(row)) }}</p>
                            </div>
                        </div>
                    </div>

                    <EmptyState v-else :icon="RotateCcw" title="No items to return" description="This purchase has no returnable items left." />
                </Card>

                <Card title="Reason">
                    <Textarea v-model="form.reason" :error="form.errors.reason" :rows="3" placeholder="e.g. Damaged goods, wrong item supplied, short expiry" />
                </Card>
            </div>

            <div class="space-y-5">
                <Card title="Return summary">
                    <dl class="space-y-3 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Selected lines</dt>
                            <dd class="font-semibold text-ink">{{ selectedRows.length }}</dd>
                        </div>
                        <div class="flex items-center justify-between border-t border-line pt-3">
                            <dt class="font-semibold text-ink">Return value</dt>
                            <dd class="font-display text-xl font-bold text-ink">{{ money(total) }}</dd>
                        </div>
                    </dl>

                    <div v-if="itemErrors.length" class="mt-3 space-y-1 rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs font-medium text-rose-700 dark:border-rose-500/20 dark:bg-rose-500/10 dark:text-rose-300">
                        <p v-for="(message, index) in itemErrors" :key="index">{{ message }}</p>
                    </div>
                    <p v-if="form.errors.purchase" class="mt-3 text-sm font-medium text-rose-600 dark:text-rose-400">{{ form.errors.purchase }}</p>

                    <div class="mt-5 space-y-2">
                        <Button type="submit" block :loading="form.processing" :disabled="selectedRows.length === 0">
                            Complete return
                        </Button>
                        <Button variant="secondary" block :href="route('purchases.show', purchase.id)">Cancel</Button>
                    </div>
                </Card>

                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-200">
                    <p class="flex items-center gap-2 font-semibold"><Info class="h-4 w-4" /> Supplier balance</p>
                    <p class="mt-1.5 leading-relaxed">Completed returns reduce the supplier payable and are recorded in the stock ledger. This action cannot be undone.</p>
                </div>

                <p class="text-xs text-ink-muted">Purchase date: {{ date(purchase.purchase_date) }}</p>
            </div>
        </form>
    </AppLayout>
</template>
