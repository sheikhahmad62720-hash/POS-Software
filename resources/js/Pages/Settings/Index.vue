<script setup>
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import Modal from '@/Components/ui/Modal.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import {
    Banknote,
    Boxes,
    FileText,
    ImagePlus,
    Palette,
    Pencil,
    Percent,
    Plus,
    Receipt,
    Save,
    Settings2,
    Store,
    Trash2,
} from 'lucide-vue-next';

const props = defineProps({
    groups: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    canManagePaymentMethods: { type: Boolean, default: false },
    logoUrl: { type: String, default: null },
});

const tabs = [
    { key: 'business', label: 'Business', icon: Store },
    { key: 'pos', label: 'POS & receipts', icon: Receipt },
    { key: 'tax', label: 'Tax', icon: Percent },
    { key: 'inventory', label: 'Inventory', icon: Boxes },
    { key: 'appearance', label: 'Appearance', icon: Palette },
    { key: 'documents', label: 'Document numbers', icon: FileText },
];

const activeTab = ref('business');

const values = {};
props.groups.forEach((group) => {
    group.items.forEach((item) => {
        if (item.key === 'appearance.brand_color' || item.key === 'business.logo_path') return;
        values[item.key] = item.value ?? '';
    });
});

const form = useForm({
    'business.name': values['business.name'] ?? '',
    'business.tagline': values['business.tagline'] ?? '',
    'business.phone': values['business.phone'] ?? '',
    'business.email': values['business.email'] ?? '',
    'business.address': values['business.address'] ?? '',
    'business.currency': values['business.currency'] ?? 'PKR',
    'business.currency_symbol': values['business.currency_symbol'] ?? 'Rs',
    'business.timezone': values['business.timezone'] ?? 'Asia/Karachi',
    'pos.invoice_prefix': values['pos.invoice_prefix'] ?? 'INV-',
    'pos.receipt_header': values['pos.receipt_header'] ?? '',
    'pos.receipt_footer': values['pos.receipt_footer'] ?? '',
    'pos.thermal_width': String(values['pos.thermal_width'] ?? '80'),
    'pos.credit_enabled': !!values['pos.credit_enabled'],
    'pos.max_discount_percent': values['pos.max_discount_percent'] ?? 0,
    'tax.enabled': !!values['tax.enabled'],
    'tax.inclusive': !!values['tax.inclusive'],
    'tax.default_rate': values['tax.default_rate'] ?? 0,
    'inventory.expiry_alert_days': values['inventory.expiry_alert_days'] ?? 30,
    'inventory.allow_negative_stock': !!values['inventory.allow_negative_stock'],
    'purchase.invoice_prefix': values['purchase.invoice_prefix'] ?? 'PUR-',
    'returns.sale_prefix': values['returns.sale_prefix'] ?? 'RET-',
    'returns.purchase_prefix': values['returns.purchase_prefix'] ?? 'PRET-',
    'appearance.default_theme': values['appearance.default_theme'] ?? 'light',
});

const brandColor = computed(() => props.groups.flatMap((group) => group.items).find((item) => item.key === 'appearance.brand_color')?.value || '#059669');

const timezoneOptions = computed(() => {
    let zones = [];

    try {
        zones = Intl.supportedValuesOf('timeZone');
    } catch {
        zones = [
            'Asia/Karachi',
            'Asia/Dubai',
            'Asia/Kolkata',
            'Asia/Riyadh',
            'Europe/London',
            'America/New_York',
            'UTC',
        ];
    }

    const current = form['business.timezone'];

    if (current && !zones.includes(current)) zones = [current, ...zones];

    return zones.map((zone) => ({ value: zone, label: zone.replaceAll('_', ' ') }));
});

const themeOptions = [
    { value: 'light', label: 'Light' },
    { value: 'dark', label: 'Dark' },
];

const widthOptions = [
    { value: '58', label: '58 mm (small thermal)' },
    { value: '80', label: '80 mm (standard thermal)' },
];

function save() {
    form.put(route('settings.update'), { preserveScroll: true });
}

/* Logo upload */
const logoForm = useForm({ logo: null });
const logoInput = ref(null);

function onLogoSelected(event) {
    logoForm.logo = event.target.files[0] ?? null;
}

function uploadLogo() {
    if (!logoForm.logo) return;

    logoForm.post(route('settings.logo'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            logoForm.reset();
            if (logoInput.value) logoInput.value.value = '';
        },
    });
}

/* Payment methods */
const methodTypes = [
    { value: 'cash', label: 'Cash' },
    { value: 'card', label: 'Card' },
    { value: 'mobile', label: 'Mobile wallet' },
    { value: 'bank', label: 'Bank transfer' },
    { value: 'other', label: 'Other' },
];

const methodModal = ref(false);
const editingMethod = ref(null);
const methodForm = useForm({
    name: '',
    code: '',
    type: 'cash',
    is_cash: true,
    requires_reference: false,
    is_active: true,
    sort_order: 0,
});

function openCreateMethod() {
    editingMethod.value = null;
    methodForm.reset();
    methodForm.clearErrors();
    methodForm.is_active = true;
    methodModal.value = true;
}

function openEditMethod(method) {
    editingMethod.value = method;
    methodForm.clearErrors();
    methodForm.name = method.name;
    methodForm.code = method.code;
    methodForm.type = method.type;
    methodForm.is_cash = !!method.is_cash;
    methodForm.requires_reference = !!method.requires_reference;
    methodForm.is_active = !!method.is_active;
    methodForm.sort_order = method.sort_order ?? 0;
    methodModal.value = true;
}

function submitMethod() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            methodModal.value = false;
            methodForm.reset();
        },
    };

    if (editingMethod.value) {
        methodForm.put(route('settings.payment-methods.update', editingMethod.value.id), options);
    } else {
        methodForm.post(route('settings.payment-methods.store'), options);
    }
}

const deletingMethod = ref(null);
const deleteForm = useForm({});

function confirmDeleteMethod() {
    deleteForm.delete(route('settings.payment-methods.destroy', deletingMethod.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            deletingMethod.value = null;
        },
    });
}

const typeLabel = (type) => methodTypes.find((item) => item.value === type)?.label ?? type;
</script>

<template>
    <Head title="Settings" />
    <AppLayout>
        <PageHeader title="Settings" subtitle="Configure how Shop 365 behaves for your store, receipts and inventory.">
            <template #actions>
                <Button size="sm" :loading="form.processing" @click="save">
                    <template #icon><Save class="h-4 w-4" /></template>
                    Save changes
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-5 xl:grid-cols-[230px_minmax(0,1fr)]">
            <div class="xl:sticky xl:top-20 xl:self-start">
                <nav class="flex gap-1 overflow-x-auto rounded-xl border border-line bg-surface p-1.5 xl:flex-col" aria-label="Settings sections">
                    <button
                        v-for="tab in tabs"
                        :key="tab.key"
                        type="button"
                        class="flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition"
                        :class="activeTab === tab.key ? 'bg-brand-600 text-white shadow-sm' : 'text-ink-muted hover:bg-surface-muted hover:text-ink'"
                        @click="activeTab = tab.key"
                    >
                        <component :is="tab.icon" class="h-4 w-4" />
                        {{ tab.label }}
                    </button>
                </nav>
            </div>

            <form class="space-y-5" @submit.prevent="save">
                <Card v-show="activeTab === 'business'">
                    <template #header>
                        <div>
                            <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                                <Store class="h-4 w-4 text-ink-muted" /> Business profile
                            </h2>
                            <p class="mt-0.5 text-sm text-ink-muted">Shown on receipts, invoices and the app sidebar.</p>
                        </div>
                    </template>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2 flex flex-col gap-4 rounded-xl border border-line bg-surface-muted/40 p-4 sm:flex-row sm:items-center">
                            <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-line bg-surface">
                                <img v-if="logoUrl" :src="logoUrl" alt="Business logo" class="h-full w-full object-contain" />
                                <ImagePlus v-else class="h-7 w-7 text-ink-soft" />
                            </div>
                            <div class="flex-1">
                                <p class="text-sm font-semibold text-ink">Business logo</p>
                                <p class="mt-0.5 text-xs text-ink-muted">PNG or JPG, up to 2 MB. Used on the sidebar and printed receipts.</p>
                                <div class="mt-3 flex flex-wrap items-center gap-2">
                                    <input ref="logoInput" type="file" accept="image/*" class="hidden" @change="onLogoSelected" />
                                    <Button type="button" size="sm" variant="secondary" @click="logoInput?.click()">Choose image</Button>
                                    <Button type="button" size="sm" :loading="logoForm.processing" :disabled="!logoForm.logo" @click="uploadLogo">Upload logo</Button>
                                    <span v-if="logoForm.logo" class="text-xs text-ink-muted">{{ logoForm.logo.name }}</span>
                                </div>
                                <p v-if="logoForm.errors.logo" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ logoForm.errors.logo }}</p>
                            </div>
                        </div>

                        <Input v-model="form['business.name']" label="Business name" :error="form.errors['business.name']" required />
                        <Input v-model="form['business.tagline']" label="Tagline" :error="form.errors['business.tagline']" />
                        <Input v-model="form['business.phone']" label="Phone" :error="form.errors['business.phone']" />
                        <Input v-model="form['business.email']" type="email" label="Email" :error="form.errors['business.email']" />
                        <div class="sm:col-span-2">
                            <Textarea v-model="form['business.address']" label="Address" :error="form.errors['business.address']" :rows="2" />
                        </div>
                        <Input v-model="form['business.currency']" label="Currency code" hint="ISO code, e.g. PKR, AED, USD" :error="form.errors['business.currency']" required />
                        <Input v-model="form['business.currency_symbol']" label="Currency symbol" hint="Shown before amounts, e.g. Rs" :error="form.errors['business.currency_symbol']" required />
                        <div class="sm:col-span-2">
                            <Select v-model="form['business.timezone']" label="Timezone" :options="timezoneOptions" :error="form.errors['business.timezone']" required />
                        </div>
                    </div>
                </Card>

                <Card v-show="activeTab === 'pos'">
                    <template #header>
                        <div>
                            <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                                <Receipt class="h-4 w-4 text-ink-muted" /> POS & receipts
                            </h2>
                            <p class="mt-0.5 text-sm text-ink-muted">Checkout behaviour, discounts and what prints on receipts.</p>
                        </div>
                    </template>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <Input v-model="form['pos.invoice_prefix']" label="Invoice prefix" hint="Example: INV-000123" :error="form.errors['pos.invoice_prefix']" required />
                        <Input v-model="form['pos.max_discount_percent']" type="number" step="0.01" min="0" max="100" label="Maximum order discount (%)" :error="form.errors['pos.max_discount_percent']" required />
                        <Select v-model="form['pos.thermal_width']" label="Thermal paper width" :options="widthOptions" :error="form.errors['pos.thermal_width']" required />
                        <div class="flex items-end">
                            <label class="flex w-full cursor-pointer items-start gap-3 rounded-xl border border-line p-4">
                                <input v-model="form['pos.credit_enabled']" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                                <span>
                                    <span class="block text-sm font-semibold text-ink">Enable customer credit</span>
                                    <span class="mt-0.5 block text-xs text-ink-muted">Allow due sales up to each customer's credit limit.</span>
                                </span>
                            </label>
                        </div>
                        <div class="sm:col-span-2">
                            <Textarea v-model="form['pos.receipt_header']" label="Receipt header" :error="form.errors['pos.receipt_header']" :rows="2" />
                        </div>
                        <div class="sm:col-span-2">
                            <Textarea v-model="form['pos.receipt_footer']" label="Receipt footer" :error="form.errors['pos.receipt_footer']" :rows="2" />
                        </div>
                    </div>
                </Card>

                <Card v-show="activeTab === 'tax'">
                    <template #header>
                        <div>
                            <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                                <Percent class="h-4 w-4 text-ink-muted" /> Tax
                            </h2>
                            <p class="mt-0.5 text-sm text-ink-muted">Tax rates are snapshotted onto sale lines at checkout.</p>
                        </div>
                    </template>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4">
                            <input v-model="form['tax.enabled']" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                            <span>
                                <span class="block text-sm font-semibold text-ink">Enable tax</span>
                                <span class="mt-0.5 block text-xs text-ink-muted">Apply the configured tax rate to taxable products.</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4">
                            <input v-model="form['tax.inclusive']" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                            <span>
                                <span class="block text-sm font-semibold text-ink">Prices include tax</span>
                                <span class="mt-0.5 block text-xs text-ink-muted">When off, tax is added on top of the selling price.</span>
                            </span>
                        </label>
                        <div class="sm:col-span-2 sm:max-w-xs">
                            <Input v-model="form['tax.default_rate']" type="number" step="0.01" min="0" max="100" label="Default tax rate (%)" hint="Pre-fills new products." :error="form.errors['tax.default_rate']" required />
                        </div>
                    </div>
                </Card>

                <Card v-show="activeTab === 'inventory'">
                    <template #header>
                        <div>
                            <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                                <Boxes class="h-4 w-4 text-ink-muted" /> Inventory
                            </h2>
                            <p class="mt-0.5 text-sm text-ink-muted">Stock alerts and checkout stock validation.</p>
                        </div>
                    </template>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <Input v-model="form['inventory.expiry_alert_days']" type="number" step="1" min="1" max="365" label="Expiry alert window (days)" hint="Products expiring within this window appear in alerts." :error="form.errors['inventory.expiry_alert_days']" required />
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-4">
                            <input v-model="form['inventory.allow_negative_stock']" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                            <span>
                                <span class="block text-sm font-semibold text-ink">Allow negative stock</span>
                                <span class="mt-0.5 block text-xs text-ink-muted">Permit selling below zero. Off is recommended for accurate stock control.</span>
                            </span>
                        </label>
                    </div>
                </Card>

                <Card v-show="activeTab === 'appearance'">
                    <template #header>
                        <div>
                            <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                                <Palette class="h-4 w-4 text-ink-muted" /> Appearance
                            </h2>
                            <p class="mt-0.5 text-sm text-ink-muted">Theme preferences for new sessions.</p>
                        </div>
                    </template>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <Select v-model="form['appearance.default_theme']" label="Default theme" :options="themeOptions" :error="form.errors['appearance.default_theme']" required />
                        <div class="rounded-xl border border-line p-4">
                            <p class="text-sm font-semibold text-ink">Brand colour</p>
                            <div class="mt-2 flex items-center gap-3">
                                <span class="h-9 w-9 rounded-lg border border-line" :style="{ backgroundColor: brandColor }" />
                                <code class="text-sm text-ink-muted">{{ brandColor }}</code>
                            </div>
                            <p class="mt-2 text-xs text-ink-muted">The brand palette is compiled into the stylesheet. Update <code>app.css</code> to change it.</p>
                        </div>
                    </div>
                </Card>

                <Card v-show="activeTab === 'documents'">
                    <template #header>
                        <div>
                            <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                                <FileText class="h-4 w-4 text-ink-muted" /> Document numbers
                            </h2>
                            <p class="mt-0.5 text-sm text-ink-muted">Prefixes used for generated invoices and returns. Numbers stay sequential.</p>
                        </div>
                    </template>

                    <div class="grid gap-5 sm:grid-cols-3">
                        <Input v-model="form['purchase.invoice_prefix']" label="Purchase prefix" :error="form.errors['purchase.invoice_prefix']" required />
                        <Input v-model="form['returns.sale_prefix']" label="Sales return prefix" :error="form.errors['returns.sale_prefix']" required />
                        <Input v-model="form['returns.purchase_prefix']" label="Purchase return prefix" :error="form.errors['returns.purchase_prefix']" required />
                    </div>
                </Card>

                <div class="flex justify-end gap-2">
                    <Button type="submit" :loading="form.processing">
                        <template #icon><Save class="h-4 w-4" /></template>
                        Save changes
                    </Button>
                </div>
            </form>
        </div>

        <Card class="mt-6" :padded="false">
            <template #header>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <Settings2 class="h-4 w-4 text-ink-muted" /> Payment methods
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Methods available at checkout, supplier payments and expenses.</p>
                    </div>
                    <Button v-if="canManagePaymentMethods" size="sm" variant="secondary" @click="openCreateMethod">
                        <template #icon><Plus class="h-4 w-4" /></template>
                        Add method
                    </Button>
                </div>
            </template>

            <div v-if="paymentMethods.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Code</th>
                            <th>Type</th>
                            <th>Cash drawer</th>
                            <th>Reference</th>
                            <th>Status</th>
                            <th class="text-right">Sort</th>
                            <th v-if="canManagePaymentMethods" class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="method in paymentMethods" :key="method.id">
                            <td class="font-semibold text-ink">{{ method.name }}</td>
                            <td class="font-mono text-xs text-ink-muted">{{ method.code }}</td>
                            <td class="text-ink-muted">{{ typeLabel(method.type) }}</td>
                            <td>
                                <Badge :variant="method.is_cash ? 'success' : 'neutral'">
                                    <Banknote class="h-3 w-3" /> {{ method.is_cash ? 'Cash' : 'Non-cash' }}
                                </Badge>
                            </td>
                            <td class="text-ink-muted">{{ method.requires_reference ? 'Required' : 'Optional' }}</td>
                            <td>
                                <Badge :variant="method.is_active ? 'success' : 'danger'" dot>{{ method.is_active ? 'Active' : 'Inactive' }}</Badge>
                            </td>
                            <td class="text-right text-ink-muted">{{ method.sort_order }}</td>
                            <td v-if="canManagePaymentMethods" class="text-right">
                                <div class="flex justify-end gap-1">
                                    <Button variant="ghost" size="xs" @click="openEditMethod(method)">
                                        <template #icon><Pencil class="h-3.5 w-3.5" /></template>
                                        Edit
                                    </Button>
                                    <Button variant="ghost" size="xs" class="text-rose-600 dark:text-rose-400" @click="deletingMethod = method">
                                        <template #icon><Trash2 class="h-3.5 w-3.5" /></template>
                                        Delete
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="p-10 text-center text-sm text-ink-muted">
                No payment methods configured. Add one so you can take payments.
            </div>
        </Card>

        <Modal
            :show="methodModal"
            :title="editingMethod ? 'Edit payment method' : 'Add payment method'"
            description="Choose whether this method affects the cash drawer and needs a reference number."
            @close="methodModal = false"
        >
            <form class="space-y-4 p-5" @submit.prevent="submitMethod">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Input v-model="methodForm.name" label="Name" :error="methodForm.errors.name" required />
                    <Input v-model="methodForm.code" label="Code" hint="Unique, e.g. CASH, CARD" :error="methodForm.errors.code" required />
                    <Select v-model="methodForm.type" label="Type" :options="methodTypes" :error="methodForm.errors.type" required />
                    <Input v-model="methodForm.sort_order" type="number" step="1" min="0" label="Sort order" :error="methodForm.errors.sort_order" />
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3">
                        <input v-model="methodForm.is_cash" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                        <span>
                            <span class="block text-sm font-semibold text-ink">Cash drawer</span>
                            <span class="text-xs text-ink-muted">Counts toward shift cash totals.</span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3">
                        <input v-model="methodForm.requires_reference" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                        <span>
                            <span class="block text-sm font-semibold text-ink">Reference required</span>
                            <span class="text-xs text-ink-muted">Ask for a transaction/reference number.</span>
                        </span>
                    </label>
                </div>

                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-line p-3">
                    <input v-model="methodForm.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                    <span class="text-sm font-semibold text-ink">Active at checkout</span>
                </label>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button type="button" variant="secondary" @click="methodModal = false">Cancel</Button>
                    <Button type="submit" :loading="methodForm.processing">{{ editingMethod ? 'Save changes' : 'Add method' }}</Button>
                </div>
            </form>
        </Modal>

        <ConfirmDialog
            :show="!!deletingMethod"
            title="Delete payment method?"
            :message="`This removes ${deletingMethod?.name || 'this method'} from the available options. Methods used by existing transactions cannot be deleted.`"
            confirm-label="Delete"
            :processing="deleteForm.processing"
            @close="deletingMethod = null"
            @confirm="confirmDeleteMethod"
        />
    </AppLayout>
</template>
