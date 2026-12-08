<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import Input from '@/Components/ui/Input.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import Modal from '@/Components/ui/Modal.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useFormat } from '@/lib/format';
import {
    ArrowLeft,
    Ban,
    CheckCircle2,
    CreditCard,
    Info,
    PackageCheck,
    Pencil,
    RotateCcw,
    Truck,
} from 'lucide-vue-next';

const props = defineProps({
    purchase: { type: Object, required: true },
    paymentMethods: { type: Array, default: () => [] },
    permissions: { type: Object, default: () => ({}) },
});

const { money, number, date, dateTime } = useFormat();

const methodOptions = computed(() => props.paymentMethods.map((method) => ({ value: method.id, label: method.name })));
const isDraft = computed(() => props.purchase.status === 'draft');
const isCancelled = computed(() => props.purchase.status === 'cancelled');

const statusVariant = (status) => ({ draft: 'neutral', received: 'success', cancelled: 'danger' }[status] || 'neutral');
const paymentVariant = (status) => ({ paid: 'success', partial: 'warning', unpaid: 'danger' }[status] || 'neutral');
const returnVariant = (status) => ({ completed: 'success', pending: 'warning', cancelled: 'danger' }[status] || 'neutral');

const showReceive = ref(false);
const receiveForm = useForm({ amount: '', payment_method_id: '', reference: '' });

function openReceive() {
    receiveForm.reset();
    receiveForm.clearErrors();
    showReceive.value = true;
}

function submitReceive() {
    receiveForm.transform((data) => ({
        payments: Number(data.amount) > 0
            ? [{ payment_method_id: data.payment_method_id, amount: data.amount, reference: data.reference || null }]
            : [],
    }));

    receiveForm.post(route('purchases.receive', props.purchase.id), {
        preserveScroll: true,
        onSuccess: () => (showReceive.value = false),
    });
}

const showCancel = ref(false);
const cancelForm = useForm({ reason: '' });

function openCancel() {
    cancelForm.reset();
    cancelForm.clearErrors();
    showCancel.value = true;
}

function submitCancel() {
    cancelForm.post(route('purchases.cancel', props.purchase.id), {
        preserveScroll: true,
        onSuccess: () => (showCancel.value = false),
    });
}

const showPay = ref(false);
const payForm = useForm({ amount: '', payment_method_id: '', reference: '' });

function openPay() {
    payForm.reset();
    payForm.clearErrors();
    payForm.amount = Number(props.purchase.due_amount) > 0 ? Number(props.purchase.due_amount).toFixed(2) : '';
    showPay.value = true;
}

function submitPay() {
    payForm.post(route('purchases.payments.store', props.purchase.id), {
        preserveScroll: true,
        onSuccess: () => (showPay.value = false),
    });
}

const receiveError = computed(() => {
    const errors = receiveForm.errors;
    return errors.payments || errors['payments.0.amount'] || errors['payments.0.payment_method_id'] || null;
});
</script>

<template>
    <Head :title="purchase.invoice_no" />
    <AppLayout>
        <PageHeader
            :title="purchase.invoice_no"
            :subtitle="purchase.supplier ? `Supplier: ${purchase.supplier.name}` : 'Purchase order'"
            :breadcrumbs="[{ label: 'Purchases', href: route('purchases.index') }, { label: purchase.invoice_no }]"
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('purchases.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    All purchases
                </Button>
                <Button v-if="isDraft && permissions.edit" variant="secondary" size="sm" :href="route('purchases.edit', purchase.id)">
                    <template #icon><Pencil class="h-4 w-4" /></template>
                    Edit draft
                </Button>
                <Button v-if="isDraft && permissions.receive" size="sm" @click="openReceive">
                    <template #icon><PackageCheck class="h-4 w-4" /></template>
                    Receive stock
                </Button>
                <Button v-if="purchase.status === 'received' && permissions.return" variant="secondary" size="sm" :href="route('purchase-returns.create', purchase.id)">
                    <template #icon><RotateCcw class="h-4 w-4" /></template>
                    Return items
                </Button>
                <Button v-if="!isCancelled && permissions.pay && purchase.due_amount > 0" variant="secondary" size="sm" @click="openPay">
                    <template #icon><CreditCard class="h-4 w-4" /></template>
                    Record payment
                </Button>
                <Button v-if="!isCancelled && permissions.cancel" variant="danger-soft" size="sm" @click="openCancel">
                    <template #icon><Ban class="h-4 w-4" /></template>
                    Cancel
                </Button>
            </template>
        </PageHeader>

        <div v-if="isDraft" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-200">
            <div class="flex items-start gap-2">
                <Info class="mt-0.5 h-4 w-4 shrink-0" />
                <p><strong>Draft purchase.</strong> Stock, weighted cost and inventory valuation are only updated once this purchase is received.</p>
            </div>
            <Button v-if="permissions.receive" size="sm" @click="openReceive">Receive stock now</Button>
        </div>

        <div v-if="isCancelled" class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-500/20 dark:bg-rose-500/10 dark:text-rose-200">
            <p><strong>This purchase was cancelled.</strong> No stock movements remain active.</p>
        </div>

        <div class="grid gap-5 xl:grid-cols-3">
            <Card class="xl:col-span-2" :padded="false">
                <template #header>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="font-display text-base font-semibold text-ink">Order overview</h2>
                        <Badge :variant="statusVariant(purchase.status)">{{ purchase.status }}</Badge>
                        <Badge :variant="paymentVariant(purchase.payment_status)">{{ purchase.payment_status }}</Badge>
                    </div>
                </template>

                <dl class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-xs text-ink-muted">Supplier</dt>
                        <dd class="mt-1 font-semibold text-ink">
                            <Link v-if="purchase.supplier" :href="route('suppliers.show', purchase.supplier.id)" class="hover:text-brand-700">{{ purchase.supplier.name }}</Link>
                            <span v-else>—</span>
                        </dd>
                        <dd v-if="purchase.supplier?.phone" class="text-xs text-ink-muted">{{ purchase.supplier.phone }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-muted">Purchase date</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ date(purchase.purchase_date) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-muted">Created by</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ purchase.creator || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-ink-muted">Received</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ purchase.received_at ? dateTime(purchase.received_at) : 'Not received' }}</dd>
                        <dd v-if="purchase.receiver" class="text-xs text-ink-muted">by {{ purchase.receiver }}</dd>
                    </div>
                </dl>

                <div class="border-t border-line">
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th class="text-right">Qty</th>
                                    <th>Unit</th>
                                    <th class="text-right">Stock qty</th>
                                    <th class="text-right">Unit cost</th>
                                    <th class="text-right">Discount</th>
                                    <th class="text-right">Tax</th>
                                    <th class="text-right">Line total</th>
                                    <th>Expiry</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="item in purchase.items" :key="item.id">
                                    <td>
                                        <p class="font-semibold text-ink">{{ item.product }}</p>
                                        <p class="text-xs text-ink-muted">{{ item.sku || 'No SKU' }}</p>
                                    </td>
                                    <td class="text-right">{{ number(item.quantity, 3) }}</td>
                                    <td class="text-ink-muted">{{ item.unit || 'Base' }}</td>
                                    <td class="text-right text-ink-muted">{{ number(item.stock_quantity, 3) }}</td>
                                    <td class="text-right">{{ money(item.unit_cost) }}</td>
                                    <td class="text-right text-ink-muted">{{ money(item.discount_amount) }}</td>
                                    <td class="text-right text-ink-muted">{{ money(item.tax_amount) }}</td>
                                    <td class="text-right font-semibold">{{ money(item.line_total) }}</td>
                                    <td class="text-xs text-ink-muted">{{ item.expiry_date ? date(item.expiry_date) : '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </Card>

            <div class="space-y-5">
                <Card title="Totals">
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Subtotal (ex-tax)</dt>
                            <dd class="font-medium text-ink">{{ money(purchase.subtotal) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Order discount</dt>
                            <dd class="font-medium text-ink">-{{ money(purchase.discount_amount) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Input tax</dt>
                            <dd class="font-medium text-ink">{{ money(purchase.tax_amount) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Additional charges</dt>
                            <dd class="font-medium text-ink">{{ money(purchase.additional_charges) }}</dd>
                        </div>
                        <div class="flex items-center justify-between border-t border-line pt-3">
                            <dt class="font-semibold text-ink">Total</dt>
                            <dd class="font-display text-lg font-bold text-ink">{{ money(purchase.total_amount) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Paid</dt>
                            <dd class="font-medium text-emerald-600 dark:text-emerald-400">{{ money(purchase.paid_amount) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-ink-muted">Due</dt>
                            <dd class="font-bold" :class="purchase.due_amount > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-ink'">{{ money(purchase.due_amount) }}</dd>
                        </div>
                    </dl>
                </Card>

                <Card v-if="purchase.notes" title="Notes">
                    <p class="whitespace-pre-line text-sm leading-relaxed text-ink-muted">{{ purchase.notes }}</p>
                </Card>
            </div>
        </div>

        <div class="mt-5 grid gap-5 xl:grid-cols-2">
            <Card :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <CreditCard class="h-4 w-4 text-ink-muted" /> Payments
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Supplier payments applied to this purchase.</p>
                    </div>
                </template>
                <div v-if="purchase.payments.length" class="divide-y divide-line">
                    <div v-for="payment in purchase.payments" :key="payment.id" class="flex items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <p class="text-sm font-semibold text-ink">{{ money(payment.amount) }}</p>
                            <p class="text-xs text-ink-muted">{{ payment.method || 'Unspecified method' }} · {{ dateTime(payment.paid_at) }}</p>
                            <p v-if="payment.reference" class="text-xs text-ink-muted">{{ payment.reference }}</p>
                        </div>
                    </div>
                </div>
                <EmptyState v-else :icon="CreditCard" title="No payments yet" description="Payments recorded against this purchase will appear here." />
            </Card>

            <Card :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <RotateCcw class="h-4 w-4 text-ink-muted" /> Purchase returns
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Items returned to the supplier from this purchase.</p>
                    </div>
                </template>
                <div v-if="purchase.returns.length" class="divide-y divide-line">
                    <div v-for="item in purchase.returns" :key="item.id" class="flex items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <Link :href="route('purchase-returns.show', item.id)" class="text-sm font-semibold text-ink hover:text-brand-700">{{ item.return_no }}</Link>
                            <p class="text-xs text-ink-muted">{{ dateTime(item.returned_at) }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-semibold text-ink">{{ money(item.total_amount) }}</p>
                            <Badge :variant="returnVariant(item.status)">{{ item.status }}</Badge>
                        </div>
                    </div>
                </div>
                <EmptyState v-else :icon="RotateCcw" title="No returns" description="Purchase returns will appear here." />
            </Card>
        </div>

        <Modal :show="showReceive" title="Receive purchase" description="This updates stock, weighted cost and inventory valuation." max-width="md" @close="showReceive = false">
            <form class="space-y-4 p-5" @submit.prevent="submitReceive">
                <div class="rounded-xl border border-line bg-surface-muted p-3 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-ink-muted">Purchase total</span>
                        <span class="font-display text-lg font-bold text-ink">{{ money(purchase.total_amount) }}</span>
                    </div>
                    <div v-if="purchase.paid_amount > 0" class="mt-1.5 flex items-center justify-between text-xs">
                        <span class="text-ink-muted">Already paid</span>
                        <span class="font-semibold text-ink">{{ money(purchase.paid_amount) }}</span>
                    </div>
                </div>

                <p class="rounded-lg border border-line bg-surface-muted/60 px-3 py-2 text-xs text-ink-muted">
                    Optionally record a payment now. Leave the amount empty to receive without a payment.
                </p>

                <Input v-model="receiveForm.amount" type="number" step="0.01" min="0" :max="purchase.due_amount" label="Payment amount" :error="receiveForm.errors.amount" placeholder="0.00" />
                <div>
                    <label class="field-label" for="receive-method">Payment method</label>
                    <select id="receive-method" v-model="receiveForm.payment_method_id" class="field">
                        <option value="">Select method</option>
                        <option v-for="method in methodOptions" :key="method.value" :value="method.value">{{ method.label }}</option>
                    </select>
                </div>
                <Input v-model="receiveForm.reference" label="Reference" :error="receiveForm.errors.reference" placeholder="Optional" />
                <p v-if="receiveError" class="text-sm font-medium text-rose-600 dark:text-rose-400">{{ receiveError }}</p>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="showReceive = false">Cancel</Button>
                    <Button type="submit" :loading="receiveForm.processing">
                        <template #icon><PackageCheck class="h-4 w-4" /></template>
                        Receive stock
                    </Button>
                </div>
            </form>
        </Modal>

        <Modal :show="showPay" title="Record supplier payment" :description="`Outstanding due: ${money(purchase.due_amount)}`" max-width="md" @close="showPay = false">
            <form class="space-y-4 p-5" @submit.prevent="submitPay">
                <Input v-model="payForm.amount" type="number" step="0.01" min="0.01" :max="purchase.due_amount" label="Amount" :error="payForm.errors.amount" required autofocus />
                <div>
                    <label class="field-label" for="pay-method">Payment method</label>
                    <select id="pay-method" v-model="payForm.payment_method_id" class="field">
                        <option value="">Select method</option>
                        <option v-for="method in methodOptions" :key="method.value" :value="method.value">{{ method.label }}</option>
                    </select>
                    <p v-if="payForm.errors.payment_method_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ payForm.errors.payment_method_id }}</p>
                </div>
                <Input v-model="payForm.reference" label="Reference" :error="payForm.errors.reference" placeholder="Cheque / transaction reference" />
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="showPay = false">Cancel</Button>
                    <Button type="submit" :loading="payForm.processing">Record payment</Button>
                </div>
            </form>
        </Modal>

        <Modal :show="showCancel" title="Cancel purchase?" description="Draft purchases can be cancelled freely. Received purchases can only be cancelled when fully unpaid and stock is still available." max-width="md" @close="showCancel = false">
            <form class="space-y-4 p-5" @submit.prevent="submitCancel">
                <Textarea v-model="cancelForm.reason" label="Cancellation reason" :error="cancelForm.errors.reason" :rows="3" placeholder="Explain why this purchase is being cancelled" />
                <p v-if="cancelForm.errors.purchase" class="text-sm font-medium text-rose-600 dark:text-rose-400">{{ cancelForm.errors.purchase }}</p>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="showCancel = false">Keep purchase</Button>
                    <Button type="submit" variant="danger" :loading="cancelForm.processing">Cancel purchase</Button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
