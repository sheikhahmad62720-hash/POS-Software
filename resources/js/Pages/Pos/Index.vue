<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import Button from '@/Components/ui/Button.vue';
import Modal from '@/Components/ui/Modal.vue';
import Badge from '@/Components/ui/Badge.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useDebounce, useFormat } from '@/lib/format';
import {
    Banknote,
    Barcode,
    Clock3,
    CreditCard,
    Minus,
    Package,
    Plus,
    Search,
    ShoppingCart,
    Trash2,
    Wallet,
} from 'lucide-vue-next';

const props = defineProps({
    shift: { type: Object, default: null },
    categories: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    customers: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    canDiscount: { type: Boolean, default: false },
    credit: { type: Object, default: () => ({ enabled: false, maxDiscountPercent: 100 }) },
    tax: { type: Object, default: () => ({ enabled: true, inclusive: false }) },
});

const { money, number, dateTime } = useFormat();

const round = (value, decimals = 2) => {
    const factor = 10 ** decimals;
    return Math.round((Number(value) || 0) * factor) / factor;
};

/* ------------------------------------------------------------------ */
/* Catalogue browsing                                                  */
/* ------------------------------------------------------------------ */

const catalog = ref([...props.products]);
const catalogLoading = ref(false);
const catalogMeta = reactive({ page: 1, lastPage: 1, total: props.products.length });
const search = ref('');
const activeCategory = ref('');
const barcodeInput = ref('');
const barcodeError = ref('');
const searchInput = ref(null);

const categoryOptions = computed(() => [{ id: '', name: 'All items' }, ...props.categories]);

function buildParams(page = 1) {
    return {
        search: search.value || undefined,
        category: activeCategory.value || undefined,
        page,
    };
}

async function fetchProducts({ append = false } = {}) {
    catalogLoading.value = true;
    try {
        const { data } = await axios.get(route('pos.products'), { params: buildParams(append ? catalogMeta.page + 1 : 1) });
        catalog.value = append ? [...catalog.value, ...data.data] : data.data;
        catalogMeta.page = data.current_page;
        catalogMeta.lastPage = data.last_page;
        catalogMeta.total = data.total;
    } catch (error) {
        // A failed catalogue request should never block an in-progress sale.
        if (!append) catalog.value = [];
    } finally {
        catalogLoading.value = false;
    }
}

const debouncedFetch = useDebounce(() => fetchProducts(), 300);
watch(search, debouncedFetch);
watch(activeCategory, () => fetchProducts());

function selectCategory(id) {
    activeCategory.value = id;
}

async function submitBarcode() {
    const term = barcodeInput.value.trim();
    if (!term) return;

    barcodeError.value = '';
    try {
        const { data } = await axios.get(route('pos.lookup'), { params: { barcode: term } });
        if (data.product) {
            addProduct(data.product);
            barcodeInput.value = '';
        } else {
            barcodeError.value = data.message || `No active product matches "${term}".`;
        }
    } catch (error) {
        barcodeError.value = 'Barcode lookup failed. Check the connection and try again.';
    }
}

/* ------------------------------------------------------------------ */
/* Cart                                                                */
/* ------------------------------------------------------------------ */

const cart = ref([]);
const customerId = ref('');
const orderDiscountInput = ref(0);
const notes = ref('');
const checkoutOpen = ref(false);
const idempotencyKey = ref('');

function newIdempotencyKey() {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) return crypto.randomUUID();
    return `pos-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

function resetIdempotency() {
    idempotencyKey.value = newIdempotencyKey();
}

resetIdempotency();

function isExpiredProduct(product) {
    if (!product?.track_expiry || !product?.expiry_date) return false;
    return product.expiry_date < new Date().toISOString().slice(0, 10);
}

function addProduct(product) {
    if (isExpiredProduct(product)) {
        barcodeError.value = `${product.name} is expired (${product.expiry_date}) and cannot be sold.`;
        return;
    }

    const existing = cart.value.find((line) => line.product_id === product.id);
    if (existing) {
        existing.quantity = round(existing.quantity + 1, 3);
    } else {
        cart.value.push({
            product_id: product.id,
            name: product.name,
            sku: product.sku,
            barcode: product.barcode,
            unit: product.unit,
            unit_price: Number(product.selling_price),
            tax_rate: Number(product.tax_rate || 0),
            stock_quantity: Number(product.stock_quantity || 0),
            quantity: 1,
            discount: 0,
        });
    }
    resetIdempotency();
}

function removeLine(index) {
    cart.value.splice(index, 1);
    resetIdempotency();
}

function increment(line) {
    line.quantity = round(Number(line.quantity) + 1, 3);
    resetIdempotency();
}

function decrement(line) {
    const next = round(Number(line.quantity) - 1, 3);
    if (next <= 0) {
        removeLine(cart.value.indexOf(line));
    } else {
        line.quantity = next;
        resetIdempotency();
    }
}

function clearCart() {
    if (cart.value.length === 0) return;
    if (!window.confirm('Clear all items from this sale?')) return;
    cart.value = [];
    orderDiscountInput.value = 0;
    customerId.value = '';
    notes.value = '';
    resetIdempotency();
}

const itemCount = computed(() => cart.value.reduce((sum, line) => sum + Number(line.quantity || 0), 0));

const prepared = computed(() =>
    cart.value.map((line) => {
        const quantity = round(Math.max(0, Number(line.quantity) || 0), 3);
        const gross = round(quantity * Number(line.unit_price || 0), 2);
        const discount = round(Math.min(Math.max(0, Number(line.discount) || 0), gross), 2);
        const rate = props.tax.enabled ? round(Number(line.tax_rate) || 0, 2) : 0;
        let lineTotal = round(gross - discount, 2);
        let net;
        let taxAmount;

        if (props.tax.inclusive) {
            net = rate > 0 ? round(lineTotal / (1 + rate / 100), 2) : lineTotal;
            taxAmount = round(lineTotal - net, 2);
        } else {
            net = lineTotal;
            taxAmount = round(net * rate / 100, 2);
            lineTotal = round(net + taxAmount, 2);
        }

        return { ...line, quantity, gross, discount, rate, net, taxAmount, lineTotal };
    }),
);

const subtotal = computed(() => round(prepared.value.reduce((sum, line) => sum + line.gross, 0), 2));
const itemDiscount = computed(() => round(prepared.value.reduce((sum, line) => sum + line.discount, 0), 2));
const discountable = computed(() => round(subtotal.value - itemDiscount.value, 2));
const maxDiscountAmount = computed(() => round(subtotal.value * (Number(props.credit.maxDiscountPercent) || 100) / 100, 2));
const orderDiscount = computed(() => {
    const requested = Math.max(0, Number(orderDiscountInput.value) || 0);
    return round(Math.min(requested, discountable.value, Math.max(0, maxDiscountAmount.value - itemDiscount.value)), 2);
});
const orderDiscountClamped = computed(() => Number(orderDiscountInput.value) > orderDiscount.value);

const totals = computed(() => {
    const baseTotal = round(prepared.value.reduce((sum, line) => sum + line.lineTotal, 0), 2);
    const lines = prepared.value.map((line) => ({ ...line }));
    let distributed = 0;

    lines.forEach((line, index) => {
        let share = 0;
        if (baseTotal > 0 && orderDiscount.value > 0) {
            if (index === lines.length - 1) {
                share = round(orderDiscount.value - distributed, 2);
            } else {
                share = round(orderDiscount.value * (line.lineTotal / baseTotal), 2);
                distributed = round(distributed + share, 2);
            }
        }
        line.line_total = round(line.lineTotal - share, 2);
        const factor = 1 + line.rate / 100;
        line.net_amount = factor > 0 ? round(line.line_total / factor, 2) : line.line_total;
        line.tax_amount = round(line.line_total - line.net_amount, 2);
    });

    const total = round(lines.reduce((sum, line) => sum + line.line_total, 0), 2);
    const taxAmount = round(lines.reduce((sum, line) => sum + line.tax_amount, 0), 2);

    return { lines, total, taxAmount };
});

function lineTotal(line) {
    const match = totals.value.lines.find((l) => l.product_id === line.product_id);
    return match ? match.line_total : 0;
}

/* ------------------------------------------------------------------ */
/* Payments                                                            */
/* ------------------------------------------------------------------ */

const payments = ref([]);
const paymentError = ref('');

const cashMethod = computed(() => props.paymentMethods.find((method) => method.is_cash));
const defaultMethod = computed(() => cashMethod.value || props.paymentMethods[0]);

function resetPayments() {
    paymentError.value = '';
    payments.value = defaultMethod.value
        ? [{ payment_method_id: defaultMethod.value.id, amount: totals.value.total, reference: '' }]
        : [];
}

function addPayment() {
    payments.value.push({ payment_method_id: defaultMethod.value?.id || '', amount: 0, reference: '' });
}

function removePayment(index) {
    payments.value.splice(index, 1);
}

function fillRemaining(index) {
    const others = round(
        payments.value.reduce((sum, payment, i) => (i === index ? sum : sum + (Number(payment.amount) || 0)), 0),
        2,
    );
    payments.value[index].amount = round(Math.max(0, totals.value.total - others), 2);
}

const tendered = computed(() => round(payments.value.reduce((sum, payment) => sum + (Number(payment.amount) || 0), 0), 2));
const change = computed(() => (tendered.value > totals.value.total ? round(tendered.value - totals.value.total, 2) : 0));
const amountDue = computed(() => round(Math.max(0, totals.value.total - Math.min(tendered.value, totals.value.total)), 2));
const hasCashPayment = computed(() =>
    payments.value.some((payment) => {
        const method = props.paymentMethods.find((m) => m.id === Number(payment.payment_method_id));
        return method?.is_cash && Number(payment.amount) > 0;
    }),
);
const selectedCustomer = computed(() => props.customers.find((customer) => customer.id === Number(customerId.value)) || null);
const paymentMethodOptions = computed(() => props.paymentMethods.map((method) => ({ value: method.id, label: method.name })));

function methodFor(payment) {
    return props.paymentMethods.find((method) => method.id === Number(payment.payment_method_id));
}

const canComplete = computed(() => {
    if (cart.value.length === 0 || checkoutForm.processing) return false;
    if (amountDue.value > 0 && !props.credit.enabled) return false;
    if (amountDue.value > 0 && !customerId.value) return false;
    if (hasCashPayment.value && !props.shift) return false;
    return payments.value.some((payment) => Number(payment.amount) > 0);
});

/* ------------------------------------------------------------------ */
/* Checkout                                                            */
/* ------------------------------------------------------------------ */

const checkoutForm = useForm({
    items: [],
    customer_id: '',
    order_discount: 0,
    notes: '',
    idempotency_key: '',
    payments: [],
});

function openCheckout() {
    if (cart.value.length === 0) return;
    paymentError.value = '';

    if (payments.value.length === 0 || payments.value.every((payment) => Number(payment.amount) === 0)) {
        resetPayments();
    }

    checkoutOpen.value = true;
    nextTick(() => {
        const first = document.querySelector('[data-payment-amount]');
        first?.focus();
        first?.select?.();
    });
}

function closeCheckout() {
    checkoutOpen.value = false;
    paymentError.value = '';
}

function submitCheckout() {
    paymentError.value = '';

    if (cart.value.length === 0) {
        paymentError.value = 'Add at least one product before completing the sale.';
        return;
    }

    if (payments.value.length === 0 || tendered.value <= 0) {
        paymentError.value = 'Enter at least one payment amount.';
        return;
    }

    for (const payment of payments.value) {
        const method = methodFor(payment);
        if (!method) {
            paymentError.value = 'Select a valid payment method for every payment.';
            return;
        }
        if (method.requires_reference && !String(payment.reference || '').trim()) {
            paymentError.value = `A reference is required for ${method.name}.`;
            return;
        }
    }

    if (amountDue.value > 0 && !props.credit.enabled) {
        paymentError.value = 'Collect the full payment to complete this sale. Customer credit is disabled.';
        return;
    }

    if (amountDue.value > 0 && !customerId.value) {
        paymentError.value = 'Select a customer before selling on credit.';
        return;
    }

    if (hasCashPayment.value && !props.shift) {
        paymentError.value = 'Open a cash shift before accepting cash payments.';
        return;
    }

    if (change.value > 0 && !hasCashPayment.value) {
        paymentError.value = 'Change can only be returned against a cash payment.';
        return;
    }

    checkoutForm.items = prepared.value.map((line) => ({
        product_id: line.product_id,
        quantity: line.quantity,
        discount: props.canDiscount ? line.discount : 0,
    }));
    checkoutForm.customer_id = customerId.value || '';
    checkoutForm.order_discount = props.canDiscount ? orderDiscount.value : 0;
    checkoutForm.notes = notes.value || '';
    checkoutForm.idempotency_key = idempotencyKey.value;
    checkoutForm.payments = payments.value
        .filter((payment) => Number(payment.amount) > 0)
        .map((payment) => ({
            payment_method_id: Number(payment.payment_method_id),
            amount: round(payment.amount, 2),
            reference: payment.reference || null,
        }));

    checkoutForm.post(route('pos.checkout'), {
        preserveScroll: true,
        preserveState: false,
        onError: () => {
            paymentError.value = 'Please review the highlighted fields and try again.';
        },
    });
}

/* ------------------------------------------------------------------ */
/* Keyboard shortcuts                                                  */
/* ------------------------------------------------------------------ */

function onKeydown(event) {
    if (event.key === 'F2') {
        event.preventDefault();
        searchInput.value?.focus();
        searchInput.value?.select?.();
    }

    if (event.key === 'F4') {
        event.preventDefault();
        if (cart.value.length > 0) openCheckout();
    }

    if (event.key === 'F8') {
        event.preventDefault();
        barcodeInput.value = '';
        document.getElementById('pos-barcode')?.focus();
    }

    if (event.key === 'Escape' && checkoutOpen.value) {
        closeCheckout();
    }
}

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
});

watch(
    () => cart.value.length,
    (length) => {
        if (length === 0) {
            payments.value = [];
            orderDiscountInput.value = 0;
        }
    },
);
</script>

<template>
    <Head title="POS Terminal" />
    <AppLayout>
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="font-display text-2xl font-bold tracking-tight text-ink">Point of sale</h1>
                <p class="mt-0.5 text-sm text-ink-muted">Scan, search and bill — shortcuts: F2 search, F4 payment, Esc close.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Badge v-if="shift" variant="success" dot>Shift open · {{ dateTime(shift.opened_at) }}</Badge>
                <Badge v-else variant="warning" dot>No open cash shift</Badge>
                <Button v-if="!shift" variant="secondary" size="sm" :href="route('shifts.index')">
                    <template #icon><Clock3 class="h-4 w-4" /></template>
                    Open shift
                </Button>
                <Button variant="secondary" size="sm" @click="clearCart" :disabled="cart.length === 0">
                    <template #icon><Trash2 class="h-4 w-4" /></template>
                    Clear
                </Button>
            </div>
        </div>

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_400px]">
            <!-- Catalogue -->
            <section class="card overflow-hidden">
                <div class="border-b border-line p-3">
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <div class="relative flex-1">
                            <Barcode class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                            <input
                                id="pos-barcode"
                                v-model="barcodeInput"
                                type="text"
                                class="field pl-9"
                                placeholder="Scan barcode or type SKU, then press Enter (F8)"
                                autocomplete="off"
                                @keydown.enter.prevent="submitBarcode"
                            />
                        </div>
                        <div class="relative flex-1">
                            <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                            <input
                                ref="searchInput"
                                v-model="search"
                                type="search"
                                class="field pl-9"
                                placeholder="Search products (F2)"
                                aria-label="Search products"
                            />
                        </div>
                    </div>
                    <p v-if="barcodeError" class="mt-2 text-xs font-medium text-rose-600 dark:text-rose-400">{{ barcodeError }}</p>

                    <div class="mt-3 flex gap-2 overflow-x-auto pb-1 scrollbar-slim">
                        <button
                            v-for="category in categoryOptions"
                            :key="category.id"
                            type="button"
                            class="shrink-0 rounded-full border px-3 py-1.5 text-xs font-semibold transition"
                            :class="activeCategory === category.id
                                ? 'border-brand-600 bg-brand-600 text-white'
                                : 'border-line bg-surface text-ink-muted hover:border-brand-300 hover:text-ink'"
                            @click="selectCategory(category.id)"
                        >
                            {{ category.name }}
                        </button>
                    </div>
                </div>

                <div class="p-3">
                    <div v-if="catalogLoading && catalog.length === 0" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        <div v-for="i in 8" :key="i" class="h-36 animate-pulse rounded-xl bg-surface-muted" />
                    </div>

                    <div v-else-if="catalog.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        <button
                            v-for="product in catalog"
                            :key="product.id"
                            type="button"
                            class="group flex flex-col overflow-hidden rounded-xl border border-line bg-surface text-left transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-raised focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/50"
                            :class="product.stock_quantity <= 0 ? 'opacity-70' : ''"
                            @click="addProduct(product)"
                        >
                            <div class="relative flex h-24 items-center justify-center bg-surface-muted">
                                <img v-if="product.image_path" :src="product.image_path" :alt="product.name" class="h-full w-full object-cover" />
                                <Package v-else class="h-8 w-8 text-ink-soft" />
                                <span class="absolute right-1.5 top-1.5">
                                    <Badge :variant="product.stock_quantity <= 0 ? 'danger' : product.stock_quantity <= 5 ? 'warning' : 'success'">
                                        {{ number(product.stock_quantity, 3) }}
                                    </Badge>
                                </span>
                            </div>
                            <div class="flex flex-1 flex-col p-2.5">
                                <p class="line-clamp-2 text-sm font-semibold leading-snug text-ink">{{ product.name }}</p>
                                <p class="mt-0.5 truncate text-[11px] text-ink-muted">{{ product.category || product.sku }}</p>
                                <div class="mt-auto flex items-end justify-between pt-2">
                                    <span class="font-display text-sm font-bold text-brand-700 dark:text-brand-400">{{ money(product.selling_price) }}</span>
                                    <span class="text-[11px] text-ink-muted">/ {{ product.unit }}</span>
                                </div>
                            </div>
                        </button>
                    </div>

                    <EmptyState
                        v-else
                        :icon="Package"
                        title="No products match"
                        description="Try a different search term or category, or check that products are active."
                    />

                    <div v-if="catalogMeta.page < catalogMeta.lastPage" class="mt-3 text-center">
                        <Button variant="secondary" size="sm" :loading="catalogLoading" @click="fetchProducts({ append: true })">
                            Load more products
                        </Button>
                    </div>
                </div>
            </section>

            <!-- Cart -->
            <section class="card flex flex-col overflow-hidden xl:sticky xl:top-20 xl:max-h-[calc(100vh-6rem)]">
                <header class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
                    <div class="flex items-center gap-2">
                        <ShoppingCart class="h-4 w-4 text-brand-600" />
                        <h2 class="font-display text-base font-semibold text-ink">Current sale</h2>
                    </div>
                    <Badge variant="brand">{{ number(itemCount, 3) }} items</Badge>
                </header>

                <div class="flex-1 overflow-y-auto scrollbar-slim">
                    <div v-if="cart.length === 0" class="px-4 py-10">
                        <EmptyState :icon="ShoppingCart" title="Cart is empty" description="Scan a barcode or tap a product to start billing." />
                    </div>

                    <ul v-else class="divide-y divide-line">
                        <li v-for="(line, index) in cart" :key="line.product_id" class="px-3 py-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-ink">{{ line.name }}</p>
                                    <p class="text-[11px] text-ink-muted">{{ line.sku }} · {{ money(line.unit_price) }} / {{ line.unit }}</p>
                                </div>
                                <button type="button" class="rounded-lg p-1 text-ink-soft transition hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-500/10" aria-label="Remove item" @click="removeLine(index)">
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </div>

                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <div class="inline-flex items-center rounded-lg border border-line">
                                    <button type="button" class="px-2 py-1.5 text-ink-muted hover:text-ink" aria-label="Decrease quantity" @click="decrement(line)">
                                        <Minus class="h-3.5 w-3.5" />
                                    </button>
                                    <input
                                        v-model.number="line.quantity"
                                        type="number"
                                        step="0.001"
                                        min="0"
                                        class="w-16 border-x border-line bg-transparent px-1 py-1 text-center text-sm font-semibold text-ink focus:outline-none"
                                        aria-label="Quantity"
                                        @change="resetIdempotency"
                                    />
                                    <button type="button" class="px-2 py-1.5 text-ink-muted hover:text-ink" aria-label="Increase quantity" @click="increment(line)">
                                        <Plus class="h-3.5 w-3.5" />
                                    </button>
                                </div>

                                <label v-if="canDiscount" class="inline-flex items-center gap-1 text-[11px] text-ink-muted">
                                    Disc.
                                    <input
                                        v-model.number="line.discount"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        class="w-16 rounded-lg border border-line bg-surface px-2 py-1 text-right text-xs text-ink focus:border-brand-500 focus:outline-none"
                                        aria-label="Line discount"
                                        @change="resetIdempotency"
                                    />
                                </label>

                                <span class="ml-auto text-sm font-bold text-ink">{{ money(lineTotal(line)) }}</span>
                            </div>

                            <p v-if="line.stock_quantity < line.quantity" class="mt-1 text-[11px] font-medium text-amber-600 dark:text-amber-400">
                                Only {{ number(line.stock_quantity, 3) }} in stock — checkout will be validated.
                            </p>
                        </li>
                    </ul>
                </div>

                <div class="space-y-3 border-t border-line bg-surface-muted/40 p-4">
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="block">
                            <span class="field-label">Customer</span>
                            <select v-model="customerId" class="field" aria-label="Customer">
                                <option value="">Walk-in customer</option>
                                <option v-for="customer in customers" :key="customer.id" :value="customer.id">
                                    {{ customer.name }}<template v-if="customer.phone"> · {{ customer.phone }}</template>
                                </option>
                            </select>
                        </label>
                        <label class="block">
                            <span class="field-label">Order discount</span>
                            <input
                                v-model.number="orderDiscountInput"
                                type="number"
                                step="0.01"
                                min="0"
                                class="field text-right"
                                :disabled="!canDiscount"
                                :max="discountable"
                                aria-label="Order discount"
                            />
                        </label>
                    </div>

                    <div v-if="orderDiscountClamped" class="rounded-lg bg-amber-50 px-3 py-2 text-[11px] font-medium text-amber-700 dark:bg-amber-500/10 dark:text-amber-300">
                        Discount clamped to {{ money(orderDiscount) }} (maximum {{ credit.maxDiscountPercent }}% of subtotal).
                    </div>

                    <details class="rounded-lg border border-line bg-surface">
                        <summary class="cursor-pointer select-none px-3 py-2 text-xs font-semibold text-ink-muted">Sale notes</summary>
                        <div class="border-t border-line p-3">
                            <textarea v-model="notes" rows="2" class="field" placeholder="Optional note on this invoice"></textarea>
                        </div>
                    </details>

                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between text-ink-muted"><dt>Subtotal</dt><dd>{{ money(subtotal) }}</dd></div>
                        <div v-if="itemDiscount > 0" class="flex justify-between text-ink-muted"><dt>Item discounts</dt><dd>−{{ money(itemDiscount) }}</dd></div>
                        <div v-if="orderDiscount > 0" class="flex justify-between text-ink-muted"><dt>Order discount</dt><dd>−{{ money(orderDiscount) }}</dd></div>
                        <div v-if="tax.enabled" class="flex justify-between text-ink-muted">
                            <dt>Tax {{ tax.inclusive ? '(included)' : '' }}</dt><dd>{{ money(totals.taxAmount) }}</dd>
                        </div>
                        <div class="flex justify-between border-t border-line pt-2 font-display text-lg font-bold text-ink">
                            <dt>Total</dt><dd>{{ money(totals.total) }}</dd>
                        </div>
                    </dl>

                    <Button block size="lg" :disabled="cart.length === 0" @click="openCheckout">
                        <template #icon><Banknote class="h-4 w-4" /></template>
                        Payment · F4
                    </Button>
                </div>
            </section>
        </div>

        <!-- Payment modal -->
        <Modal :show="checkoutOpen" title="Take payment" :description="`Invoice total ${money(totals.total)} · ${number(itemCount, 3)} items`" max-width="lg" @close="closeCheckout">
            <div class="space-y-5 p-5">
                <div v-if="!shift" class="flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
                    <Clock3 class="mt-0.5 h-4 w-4 shrink-0" />
                    <p>No cash shift is open. Cash payments require an open shift — card or bank payments can still be received.</p>
                </div>

                <div class="rounded-xl border border-line bg-surface-muted/50 p-4">
                    <div class="flex items-baseline justify-between">
                        <span class="text-sm text-ink-muted">Amount to collect</span>
                        <span class="font-display text-2xl font-bold text-ink">{{ money(totals.total) }}</span>
                    </div>
                    <div class="mt-2 grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <p class="text-xs text-ink-muted">Tendered</p>
                            <p class="font-semibold text-ink">{{ money(tendered) }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-xs text-ink-muted">{{ amountDue > 0 ? 'Remaining due' : 'Change due' }}</p>
                            <p class="font-semibold" :class="amountDue > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">
                                {{ money(amountDue > 0 ? amountDue : change) }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-semibold text-ink">Payments</p>
                        <Button variant="secondary" size="xs" @click="addPayment">
                            <template #icon><Plus class="h-3.5 w-3.5" /></template>
                            Split payment
                        </Button>
                    </div>

                    <div v-for="(payment, index) in payments" :key="index" class="rounded-xl border border-line p-3">
                        <div class="grid gap-2 sm:grid-cols-[1fr_130px_auto]">
                            <label class="block">
                                <span class="field-label">Method</span>
                                <select v-model="payment.payment_method_id" class="field" @change="resetIdempotency">
                                    <option value="">Select method</option>
                                    <option v-for="method in paymentMethods" :key="method.id" :value="method.id">{{ method.name }}</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="field-label">Amount</span>
                                <input
                                    v-model.number="payment.amount"
                                    data-payment-amount
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    class="field text-right"
                                    :placeholder="money(0, { bare: true })"
                                />
                                <button type="button" class="mt-1 text-[11px] font-medium text-brand-700 hover:underline dark:text-brand-400" @click="fillRemaining(index)">
                                    Fill remaining
                                </button>
                            </label>
                            <div class="flex items-end">
                                <Button variant="ghost" size="sm" :disabled="payments.length <= 1" aria-label="Remove payment" @click="removePayment(index)">
                                    <template #icon><Trash2 class="h-4 w-4" /></template>
                                </Button>
                            </div>
                        </div>
                        <label v-if="methodFor(payment)?.requires_reference" class="mt-2 block">
                            <span class="field-label">Reference <span class="text-rose-500">*</span></span>
                            <input v-model="payment.reference" type="text" class="field" placeholder="Transaction / approval reference" />
                        </label>
                    </div>

                    <p v-if="payments.length === 0" class="rounded-lg border border-dashed border-line px-3 py-4 text-center text-xs text-ink-muted">
                        No active payment methods are configured. Add one in Settings.
                    </p>
                </div>

                <div v-if="amountDue > 0" class="space-y-3 rounded-xl border border-line p-3">
                    <div class="flex items-start gap-2 text-xs" :class="credit.enabled ? 'text-ink-muted' : 'text-rose-600 dark:text-rose-400'">
                        <CreditCard class="mt-0.5 h-4 w-4 shrink-0" />
                        <p v-if="credit.enabled">
                            Selling {{ money(amountDue) }} on credit. A customer is required; the credit limit is validated on the server.
                            <template v-if="selectedCustomer"> Available credit {{ money(selectedCustomer.credit_limit) }} limit.</template>
                        </p>
                        <p v-else>
                            Customer credit is disabled. Collect the full amount to complete the sale.
                        </p>
                    </div>
                    <label v-if="credit.enabled && !customerId" class="block">
                        <span class="field-label">Customer for credit sale <span class="text-rose-500">*</span></span>
                        <select v-model="customerId" class="field">
                            <option value="">Select customer</option>
                            <option v-for="customer in customers" :key="customer.id" :value="customer.id">{{ customer.name }} · {{ customer.phone || 'No phone' }}</option>
                        </select>
                    </label>
                </div>

                <p v-if="paymentError" class="rounded-lg bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700 dark:bg-rose-500/10 dark:text-rose-300">{{ paymentError }}</p>
                <ul v-if="Object.keys(checkoutForm.errors).length" class="list-inside list-disc rounded-lg bg-rose-50 px-4 py-2 text-xs text-rose-700 dark:bg-rose-500/10 dark:text-rose-300">
                    <li v-for="(error, key) in checkoutForm.errors" :key="key">{{ error }}</li>
                </ul>
            </div>

            <template #footer>
                <Button variant="secondary" @click="closeCheckout">Cancel</Button>
                <Button :loading="checkoutForm.processing" :disabled="!canComplete" @click="submitCheckout">
                    <template #icon><Wallet class="h-4 w-4" /></template>
                    Complete sale
                </Button>
            </template>
        </Modal>
    </AppLayout>
</template>
