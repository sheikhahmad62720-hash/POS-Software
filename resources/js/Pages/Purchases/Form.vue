<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import { useFormat } from '@/lib/format';
import {
    ArrowLeft,
    CalendarDays,
    Info,
    Package,
    Plus,
    Save,
    Trash2,
    Truck,
} from 'lucide-vue-next';

const props = defineProps({
    purchase: { type: Object, default: null },
    suppliers: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    units: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    defaultTaxRate: { type: Number, default: 0 },
});

const { money, number } = useFormat();

const isEdit = computed(() => !!props.purchase);

const num = (value) => {
    const parsed = Number(value ?? 0);
    return Number.isFinite(parsed) ? parsed : 0;
};
const round2 = (value) => Math.round((num(value) + Number.EPSILON) * 100) / 100;
const round3 = (value) => Math.round((num(value) + Number.EPSILON) * 1000) / 1000;

let keyCounter = 0;
const nextKey = () => `line-${++keyCounter}`;

function unitFactor(unitId) {
    const unit = props.units.find((item) => Number(item.id) === Number(unitId));
    return unit ? num(unit.conversion_factor) || 1 : 1;
}

function blankLine() {
    return {
        key: nextKey(),
        product_id: '',
        unit_id: '',
        quantity: 1,
        unit_cost: '',
        discount_amount: 0,
        tax_rate: props.defaultTaxRate || 0,
        conversion_factor: 1,
        expiry_date: '',
    };
}

const initialLines = props.purchase?.items?.length
    ? props.purchase.items.map((item) => ({
          key: nextKey(),
          product_id: item.product_id,
          unit_id: item.unit_id,
          quantity: item.quantity,
          unit_cost: item.unit_cost,
          discount_amount: item.discount_amount,
          tax_rate: item.tax_rate,
          conversion_factor: item.conversion_factor || 1,
          expiry_date: item.expiry_date || '',
      }))
    : [blankLine()];

const form = useForm({
    supplier_id: props.purchase?.supplier_id || '',
    purchase_date: props.purchase?.purchase_date || new Date().toISOString().slice(0, 10),
    notes: props.purchase?.notes || '',
    additional_charges: props.purchase?.additional_charges ?? 0,
    discount_amount: props.purchase?.discount_amount ?? 0,
    items: initialLines,
});

function addLine() {
    form.items.push(blankLine());
}

function removeLine(index) {
    if (form.items.length === 1) return;
    form.items.splice(index, 1);
}

function onProductChange(line) {
    const product = props.products.find((item) => Number(item.id) === Number(line.product_id));

    if (!product) {
        line.unit_id = '';
        line.conversion_factor = 1;
        return;
    }

    line.unit_id = product.unit_id || '';
    line.unit_cost = product.cost_price ?? 0;
    line.tax_rate = product.tax_rate ?? props.defaultTaxRate;
    line.conversion_factor = unitFactor(product.unit_id);

    if (!num(line.quantity)) line.quantity = 1;
}

function onUnitChange(line) {
    line.conversion_factor = unitFactor(line.unit_id);
}

const lineGross = (line) => round2(num(line.quantity) * num(line.unit_cost));
const lineNet = (line) => round2(Math.max(0, lineGross(line) - num(line.discount_amount)));
const lineTax = (line) => round2((lineNet(line) * num(line.tax_rate)) / 100);
const lineTotal = (line) => round2(lineNet(line) + lineTax(line));
const lineStock = (line) => round3(num(line.quantity) * (num(line.conversion_factor) || 1));

const subtotal = computed(() => round2(form.items.reduce((sum, line) => sum + lineNet(line), 0)));
const taxTotal = computed(() => round2(form.items.reduce((sum, line) => sum + lineTax(line), 0)));
const orderDiscount = computed(() => round2(form.discount_amount));
const additionalCharges = computed(() => round2(form.additional_charges));
const grandTotal = computed(() => round2(Math.max(0, subtotal.value + taxTotal.value - orderDiscount.value + additionalCharges.value)));

function errorFor(index, field) {
    return form.errors[`items.${index}.${field}`];
}

function submit() {
    form.transform((data) => ({
        supplier_id: data.supplier_id,
        purchase_date: data.purchase_date || null,
        status: 'draft',
        notes: data.notes || null,
        additional_charges: round2(data.additional_charges),
        discount_amount: round2(data.discount_amount),
        items: data.items.map((line) => ({
            product_id: line.product_id,
            unit_id: line.unit_id || null,
            quantity: round3(line.quantity),
            unit_cost: round2(line.unit_cost),
            discount_amount: round2(line.discount_amount),
            tax_rate: round2(line.tax_rate),
            conversion_factor: num(line.conversion_factor) || 1,
            stock_quantity: lineStock(line),
            expiry_date: line.expiry_date || null,
        })),
    }));

    const options = { preserveScroll: true };

    if (isEdit.value) {
        form.put(route('purchases.update', props.purchase.id), options);
    } else {
        form.post(route('purchases.store'), options);
    }
}
</script>

<template>
    <Head :title="isEdit ? `Edit ${purchase.invoice_no}` : 'New purchase'" />
    <AppLayout>
        <PageHeader
            :title="isEdit ? `Edit ${purchase.invoice_no}` : 'New purchase order'"
            :subtitle="isEdit ? 'Update this draft before receiving stock.' : 'Record supplier goods as a draft, then receive them to update stock.'"
            :breadcrumbs="[{ label: 'Purchases', href: route('purchases.index') }, { label: isEdit ? purchase.invoice_no : 'New purchase' }]"
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('purchases.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    Back to purchases
                </Button>
            </template>
        </PageHeader>

        <form class="grid gap-5 xl:grid-cols-3" @submit.prevent="submit">
            <div class="space-y-5 xl:col-span-2">
                <Card title="Purchase details" description="Header information for this order.">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="field-label" for="purchase-supplier">Supplier <span class="text-rose-500">*</span></label>
                            <select id="purchase-supplier" v-model="form.supplier_id" class="field" :class="form.errors.supplier_id ? 'field-error' : ''">
                                <option value="">Select supplier</option>
                                <option v-for="supplier in suppliers" :key="supplier.id" :value="supplier.id">
                                    {{ supplier.name }}<template v-if="supplier.company_name"> · {{ supplier.company_name }}</template>
                                </option>
                            </select>
                            <p v-if="form.errors.supplier_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ form.errors.supplier_id }}</p>
                        </div>
                        <Input v-model="form.purchase_date" type="date" label="Purchase date" :error="form.errors.purchase_date" />
                    </div>
                </Card>

                <Card :padded="false">
                    <template #header>
                        <div>
                            <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                                <Package class="h-4 w-4 text-ink-muted" /> Purchase items
                            </h2>
                            <p class="mt-0.5 text-sm text-ink-muted">Set quantity, unit cost, tax and optional expiry per line.</p>
                        </div>
                    </template>
                    <template #actions>
                        <Button variant="secondary" size="sm" @click="addLine">
                            <template #icon><Plus class="h-4 w-4" /></template>
                            Add item
                        </Button>
                    </template>

                    <div class="space-y-4 p-4">
                        <div
                            v-for="(line, index) in form.items"
                            :key="line.key"
                            class="rounded-xl border border-line bg-surface-muted/40 p-4"
                        >
                            <div class="mb-3 flex items-center justify-between gap-2">
                                <p class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Item {{ index + 1 }}</p>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium text-rose-600 transition hover:bg-rose-50 disabled:opacity-40 dark:text-rose-400 dark:hover:bg-rose-500/10"
                                    :disabled="form.items.length === 1"
                                    @click="removeLine(index)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" /> Remove
                                </button>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
                                <div class="lg:col-span-6">
                                    <label class="field-label" :for="`product-${line.key}`">Product <span class="text-rose-500">*</span></label>
                                    <select
                                        :id="`product-${line.key}`"
                                        v-model="line.product_id"
                                        class="field"
                                        :class="errorFor(index, 'product_id') ? 'field-error' : ''"
                                        @change="onProductChange(line)"
                                    >
                                        <option value="">Select product</option>
                                        <option v-for="product in products" :key="product.id" :value="product.id">
                                            {{ product.name }}<template v-if="product.sku"> · {{ product.sku }}</template>
                                        </option>
                                    </select>
                                    <p v-if="errorFor(index, 'product_id')" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ errorFor(index, 'product_id') }}</p>
                                </div>

                                <div class="lg:col-span-3">
                                    <label class="field-label" :for="`unit-${line.key}`">Unit</label>
                                    <select :id="`unit-${line.key}`" v-model="line.unit_id" class="field" :class="errorFor(index, 'unit_id') ? 'field-error' : ''" @change="onUnitChange(line)">
                                        <option value="">Base unit</option>
                                        <option v-for="unit in units" :key="unit.id" :value="unit.id">{{ unit.short_name || unit.name }}</option>
                                    </select>
                                    <p v-if="errorFor(index, 'unit_id')" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ errorFor(index, 'unit_id') }}</p>
                                </div>

                                <div class="lg:col-span-3">
                                    <label class="field-label" :for="`qty-${line.key}`">Quantity <span class="text-rose-500">*</span></label>
                                    <input :id="`qty-${line.key}`" v-model="line.quantity" type="number" step="0.001" min="0.001" class="field" :class="errorFor(index, 'quantity') ? 'field-error' : ''" />
                                    <p v-if="errorFor(index, 'quantity')" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ errorFor(index, 'quantity') }}</p>
                                </div>

                                <div class="lg:col-span-3">
                                    <label class="field-label" :for="`cost-${line.key}`">Unit cost <span class="text-rose-500">*</span></label>
                                    <input :id="`cost-${line.key}`" v-model="line.unit_cost" type="number" step="0.01" min="0" class="field" :class="errorFor(index, 'unit_cost') ? 'field-error' : ''" />
                                    <p v-if="errorFor(index, 'unit_cost')" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ errorFor(index, 'unit_cost') }}</p>
                                </div>

                                <div class="lg:col-span-2">
                                    <label class="field-label" :for="`discount-${line.key}`">Discount</label>
                                    <input :id="`discount-${line.key}`" v-model="line.discount_amount" type="number" step="0.01" min="0" class="field" :class="errorFor(index, 'discount_amount') ? 'field-error' : ''" />
                                    <p v-if="errorFor(index, 'discount_amount')" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ errorFor(index, 'discount_amount') }}</p>
                                </div>

                                <div class="lg:col-span-2">
                                    <label class="field-label" :for="`tax-${line.key}`">Tax %</label>
                                    <input :id="`tax-${line.key}`" v-model="line.tax_rate" type="number" step="0.01" min="0" max="100" class="field" :class="errorFor(index, 'tax_rate') ? 'field-error' : ''" />
                                    <p v-if="errorFor(index, 'tax_rate')" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ errorFor(index, 'tax_rate') }}</p>
                                </div>

                                <div class="lg:col-span-2">
                                    <label class="field-label" :for="`conversion-${line.key}`">Factor</label>
                                    <input :id="`conversion-${line.key}`" v-model="line.conversion_factor" type="number" step="0.0001" min="0.0001" class="field" :class="errorFor(index, 'conversion_factor') ? 'field-error' : ''" />
                                    <p v-if="errorFor(index, 'conversion_factor')" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ errorFor(index, 'conversion_factor') }}</p>
                                </div>

                                <div class="lg:col-span-4">
                                    <label class="field-label" :for="`expiry-${line.key}`">Expiry date</label>
                                    <input :id="`expiry-${line.key}`" v-model="line.expiry_date" type="date" class="field" :class="errorFor(index, 'expiry_date') ? 'field-error' : ''" />
                                    <p v-if="errorFor(index, 'expiry_date')" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ errorFor(index, 'expiry_date') }}</p>
                                </div>
                            </div>

                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-xs text-ink-muted">
                                <span>Stock quantity: <span class="font-semibold text-ink">{{ number(lineStock(line), 3) }}</span></span>
                                <span>Net {{ money(lineNet(line)) }} · Tax {{ money(lineTax(line)) }} · Line total <span class="font-semibold text-ink">{{ money(lineTotal(line)) }}</span></span>
                            </div>
                        </div>

                        <p v-if="form.errors.items && typeof form.errors.items === 'string'" class="text-sm font-medium text-rose-600 dark:text-rose-400">{{ form.errors.items }}</p>
                    </div>
                </Card>

                <Card title="Notes">
                    <Textarea v-model="form.notes" :error="form.errors.notes" :rows="3" placeholder="Delivery notes, reference numbers or internal remarks" />
                </Card>
            </div>

            <div class="space-y-5">
                <Card title="Summary" description="Totals are calculated on the server when saved.">
                    <dl class="space-y-3 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Items subtotal (ex-tax)</dt>
                            <dd class="font-semibold text-ink">{{ money(subtotal) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Input tax</dt>
                            <dd class="font-semibold text-ink">{{ money(taxTotal) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-muted">Order discount</dt>
                            <dd class="w-28">
                                <input v-model="form.discount_amount" type="number" step="0.01" min="0" class="field py-1.5 text-right" aria-label="Order discount" />
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-ink-muted">Additional charges</dt>
                            <dd class="w-28">
                                <input v-model="form.additional_charges" type="number" step="0.01" min="0" class="field py-1.5 text-right" aria-label="Additional charges" />
                            </dd>
                        </div>
                        <div class="flex items-center justify-between border-t border-line pt-3">
                            <dt class="font-semibold text-ink">Purchase total</dt>
                            <dd class="font-display text-xl font-bold text-ink">{{ money(grandTotal) }}</dd>
                        </div>
                    </dl>
                    <p v-if="form.errors.discount_amount" class="mt-2 text-xs font-medium text-rose-600 dark:text-rose-400">{{ form.errors.discount_amount }}</p>
                    <p v-if="form.errors.additional_charges" class="mt-2 text-xs font-medium text-rose-600 dark:text-rose-400">{{ form.errors.additional_charges }}</p>

                    <div class="mt-5 space-y-2">
                        <Button type="submit" block :loading="form.processing">
                            <template #icon><Save class="h-4 w-4" /></template>
                            {{ isEdit ? 'Save draft changes' : 'Save draft purchase' }}
                        </Button>
                        <Button variant="secondary" block :href="isEdit ? route('purchases.show', purchase.id) : route('purchases.index')">Cancel</Button>
                    </div>
                </Card>

                <div class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-800 dark:border-sky-500/20 dark:bg-sky-500/10 dark:text-sky-200">
                    <p class="flex items-center gap-2 font-semibold"><Info class="h-4 w-4" /> Draft workflow</p>
                    <p class="mt-1.5 leading-relaxed">
                        Saving creates a draft and does not change stock. Open the purchase and choose <strong>Receive stock</strong> to update inventory, weighted cost and optional payment.
                    </p>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
