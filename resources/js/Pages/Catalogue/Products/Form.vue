<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import Button from '@/Components/ui/Button.vue';
import { useFormat } from '@/lib/format';
import { ArrowLeft, Image as ImageIcon, Save, Trash2, Upload } from 'lucide-vue-next';

const props = defineProps({
    product: { type: Object, default: null },
    categories: { type: Array, default: () => [] },
    units: { type: Array, default: () => [] },
    canViewCost: { type: Boolean, default: false },
    defaultTaxRate: { type: Number, default: 0 },
});

const { money } = useFormat();
const isEdit = computed(() => !!props.product);
const imagePreview = ref(props.product?.image_url || null);
const fileInput = ref(null);

const form = useForm({
    name: props.product?.name || '',
    sku: props.product?.sku || '',
    barcode: props.product?.barcode || '',
    category_id: props.product?.category_id || '',
    unit_id: props.product?.unit_id || '',
    description: props.product?.description || '',
    cost_price: props.product?.cost_price ?? 0,
    selling_price: props.product?.selling_price ?? 0,
    wholesale_price: props.product?.wholesale_price ?? 0,
    tax_rate: props.product?.tax_rate ?? props.defaultTaxRate ?? 0,
    stock_quantity: 0,
    min_stock_level: props.product?.min_stock_level ?? 0,
    track_expiry: props.product?.track_expiry ?? false,
    expiry_date: props.product?.expiry_date || '',
    is_active: props.product?.is_active ?? true,
    image: null,
    remove_image: false,
});

watch(
    () => form.track_expiry,
    (track) => {
        if (!track) form.expiry_date = '';
    },
);

const margin = computed(() => {
    const selling = Number(form.selling_price) || 0;
    const cost = Number(form.cost_price) || 0;
    if (selling <= 0) return null;
    return ((selling - cost) / selling) * 100;
});

function onImage(event) {
    const file = event.target.files?.[0] || null;
    form.image = file;
    if (file) form.remove_image = false;
    if (imagePreview.value?.startsWith('blob:')) URL.revokeObjectURL(imagePreview.value);
    imagePreview.value = file ? URL.createObjectURL(file) : props.product?.image_url || null;
}

function clearImage() {
    form.image = null;
    form.remove_image = true;
    imagePreview.value = null;
    if (fileInput.value) fileInput.value.value = '';
}

onBeforeUnmount(() => {
    if (imagePreview.value?.startsWith('blob:')) URL.revokeObjectURL(imagePreview.value);
});

function submit() {
    form.transform((data) => {
        const payload = { ...data };
        if (!payload.image) delete payload.image;
        if (!payload.track_expiry) payload.expiry_date = null;
        if (!props.canViewCost) {
            payload.cost_price = props.product?.cost_price ?? 0;
        }
        if (isEdit.value) {
            delete payload.stock_quantity;
        } else {
            delete payload.remove_image;
        }
        return payload;
    });

    const options = {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => form.reset('image'),
    };

    if (isEdit.value) {
        form.put(route('products.update', props.product.id), options);
    } else {
        form.post(route('products.store'), options);
    }
}

const categoryOptions = computed(() => props.categories.map((category) => ({ value: category.id, label: category.name })));
const unitOptions = computed(() => props.units.map((unit) => ({ value: unit.id, label: `${unit.name} (${unit.short_name})` })));
</script>

<template>
    <Head :title="isEdit ? 'Edit product' : 'New product'" />
    <AppLayout>
        <PageHeader
            :title="isEdit ? `Edit ${product.name}` : 'New product'"
            :subtitle="isEdit ? 'Update pricing, packaging and availability. Stock is managed from inventory.' : 'Add a new item to your catalogue and optionally record opening stock.'"
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('products.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    Back to products
                </Button>
            </template>
        </PageHeader>

        <form class="grid gap-5 xl:grid-cols-3" @submit.prevent="submit">
            <div class="space-y-5 xl:col-span-2">
                <Card title="Product details" description="Basic identification and catalogue placement.">
                    <div class="space-y-4">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <Input v-model="form.name" label="Product name" :error="form.errors.name" required autofocus placeholder="e.g. Fresh Milk 1L" />
                            <Select v-model="form.category_id" label="Category" :options="categoryOptions" placeholder="Uncategorised" :error="form.errors.category_id" />
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <Input v-model="form.sku" label="SKU" :error="form.errors.sku" placeholder="Leave blank to auto-generate" hint="Unique stock keeping unit" />
                            <Input v-model="form.barcode" label="Barcode" :error="form.errors.barcode" placeholder="Scan or type barcode" hint="Used by the POS scanner" />
                        </div>
                        <Textarea v-model="form.description" label="Description" :error="form.errors.description" :rows="3" placeholder="Optional details shown on the product page" />
                    </div>
                </Card>

                <Card title="Pricing & tax" description="Prices are stored as decimals and snapshotted on every sale.">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Input v-if="canViewCost" v-model="form.cost_price" type="number" step="0.01" min="0" label="Cost price" :error="form.errors.cost_price" required>
                            <template #prefix><span class="text-xs">{{ $page.props.settings?.business?.currency_symbol || 'Rs' }}</span></template>
                        </Input>
                        <Input v-model="form.selling_price" type="number" step="0.01" min="0" label="Selling price" :error="form.errors.selling_price" required>
                            <template #prefix><span class="text-xs">{{ $page.props.settings?.business?.currency_symbol || 'Rs' }}</span></template>
                        </Input>
                        <Input v-model="form.wholesale_price" type="number" step="0.01" min="0" label="Wholesale price" :error="form.errors.wholesale_price">
                            <template #prefix><span class="text-xs">{{ $page.props.settings?.business?.currency_symbol || 'Rs' }}</span></template>
                        </Input>
                        <Input v-model="form.tax_rate" type="number" step="0.01" min="0" max="100" label="Tax rate (%)" :error="form.errors.tax_rate" />
                        <div class="flex flex-col justify-end">
                            <div class="rounded-lg border border-line bg-surface-muted/60 px-3 py-2.5">
                                <p class="text-xs text-ink-muted">Gross margin</p>
                                <p class="font-display text-lg font-bold text-ink">{{ margin === null ? '—' : `${margin.toFixed(1)}%` }}</p>
                            </div>
                        </div>
                    </div>
                </Card>

                <Card title="Stock & expiry" description="Opening stock is recorded as an inventory ledger movement.">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <Select v-model="form.unit_id" label="Selling unit" :options="unitOptions" :error="form.errors.unit_id" required />
                        <Input v-if="!isEdit" v-model="form.stock_quantity" type="number" step="0.001" min="0" label="Opening stock" :error="form.errors.stock_quantity" hint="Optional — creates an opening movement" />
                        <div v-else class="flex flex-col justify-end">
                            <div class="rounded-lg border border-line bg-surface-muted/60 px-3 py-2.5">
                                <p class="text-xs text-ink-muted">Current stock</p>
                                <p class="font-display text-lg font-bold text-ink">{{ Number(product.stock_quantity).toLocaleString('en-PK', { maximumFractionDigits: 3 }) }} {{ product.unit }}</p>
                            </div>
                        </div>
                        <Input v-model="form.min_stock_level" type="number" step="0.001" min="0" label="Minimum stock level" :error="form.errors.min_stock_level" hint="Alerts trigger at or below this level" />
                    </div>
                    <div class="mt-4 space-y-3">
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input v-model="form.track_expiry" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                            Track expiry date for this product
                        </label>
                        <Input v-if="form.track_expiry" v-model="form.expiry_date" type="date" label="Expiry date" :error="form.errors.expiry_date" />
                    </div>
                </Card>
            </div>

            <div class="space-y-5">
                <Card title="Product image" description="Square images look best in the POS.">
                    <div class="space-y-3">
                        <div class="flex aspect-square w-full items-center justify-center overflow-hidden rounded-xl border border-dashed border-line bg-surface-muted/50">
                            <img v-if="imagePreview" :src="imagePreview" alt="Product preview" class="h-full w-full object-cover" />
                            <div v-else class="flex flex-col items-center gap-2 text-ink-soft">
                                <ImageIcon class="h-8 w-8" />
                                <p class="text-xs">No image selected</p>
                            </div>
                        </div>
                        <input ref="fileInput" type="file" accept="image/*" class="field text-xs" @change="onImage" />
                        <p v-if="form.errors.image" class="text-xs text-rose-600">{{ form.errors.image }}</p>
                        <Button v-if="imagePreview" variant="danger-soft" size="sm" block @click="clearImage">
                            <template #icon><Trash2 class="h-4 w-4" /></template>
                            Remove selection
                        </Button>
                    </div>
                </Card>

                <Card title="Availability">
                    <label class="flex items-center gap-2 text-sm text-ink">
                        <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                        Active and available for sale
                    </label>
                    <p class="mt-1.5 text-xs text-ink-muted">Inactive products are hidden from the POS but remain in reports.</p>
                </Card>

                <Card>
                    <div class="space-y-2">
                        <Button type="submit" block :loading="form.processing">
                            <template #icon><Save class="h-4 w-4" /></template>
                            {{ isEdit ? 'Save changes' : 'Create product' }}
                        </Button>
                        <Button variant="secondary" block :href="isEdit ? route('products.show', product.id) : route('products.index')">Cancel</Button>
                    </div>
                </Card>
            </div>
        </form>
    </AppLayout>
</template>
