<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import Modal from '@/Components/ui/Modal.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useFormat } from '@/lib/format';
import {
    ArrowLeft,
    Banknote,
    CreditCard,
    FileText,
    Printer,
    RotateCcw,
    ShieldAlert,
    Store,
    UserRound,
} from 'lucide-vue-next';

const props = defineProps({
    sale: { type: Object, required: true },
    canVoid: { type: Boolean, default: false },
    canReturn: { type: Boolean, default: false },
    canReprint: { type: Boolean, default: false },
    printReceipt: { type: Boolean, default: false },
});

const { money, number, dateTime } = useFormat();

const voidOpen = ref(false);
const voidReason = ref('');
const voiding = ref(false);

const paymentVariants = { paid: 'success', partial: 'warning', unpaid: 'danger' };
const statusVariants = { completed: 'success', voided: 'danger' };

function openThermal() {
    window.open(route('sales.receipt', { sale: props.sale.id, format: 'thermal' }), '_blank');
}

function openA4() {
    window.open(route('sales.receipt', { sale: props.sale.id, format: 'a4' }), '_blank');
}

function submitVoid() {
    voiding.value = true;
    router.post(route('sales.void', props.sale.id), { reason: voidReason.value }, {
        preserveScroll: true,
        onFinish: () => {
            voiding.value = false;
            voidOpen.value = false;
        },
    });
}

function printOnLoad(event) {
    try {
        event.target.contentWindow?.focus();
        event.target.contentWindow?.print();
    } catch (error) {
        // Printing can be blocked by the browser; the print buttons remain available.
    }
}

</script>

<template>
    <Head :title="sale.invoice_no" />
    <AppLayout>
        <PageHeader :title="sale.invoice_no" :subtitle="`${sale.customer?.name || 'Walk-in customer'} · ${dateTime(sale.sale_date)}`">
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('sales.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    Sales
                </Button>
                <Button v-if="canReprint" variant="secondary" size="sm" @click="openThermal">
                    <template #icon><Printer class="h-4 w-4" /></template>
                    Thermal receipt
                </Button>
                <Button v-if="canReprint" variant="secondary" size="sm" @click="openA4">
                    <template #icon><FileText class="h-4 w-4" /></template>
                    A4 invoice
                </Button>
                <Button v-if="canReturn && sale.status === 'completed'" variant="secondary" size="sm" :href="route('returns.create', { sale: sale.id })">
                    <template #icon><RotateCcw class="h-4 w-4" /></template>
                    Return items
                </Button>
                <Button v-if="canVoid && sale.status === 'completed'" variant="danger" size="sm" @click="voidOpen = true">
                    <template #icon><ShieldAlert class="h-4 w-4" /></template>
                    Void sale
                </Button>
            </template>
        </PageHeader>

        <div v-if="printReceipt" class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-800 dark:border-brand-500/20 dark:bg-brand-500/10 dark:text-brand-200">
            <p class="flex items-center gap-2 font-medium"><Printer class="h-4 w-4" /> Sale completed. The receipt should open in a new tab — use the print buttons if your browser blocked it.</p>
            <Button size="sm" @click="openThermal">Print receipt</Button>
        </div>

        <div class="grid gap-5 xl:grid-cols-3">
            <div class="space-y-5 xl:col-span-2">
                <Card title="Sale summary" description="Totals are stored exactly as charged at the time of sale.">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <Badge :variant="statusVariants[sale.status] || 'neutral'" dot>{{ sale.status }}</Badge>
                        <Badge :variant="paymentVariants[sale.payment_status] || 'neutral'" dot>{{ sale.payment_status }}</Badge>
                        <Badge v-if="sale.shift" variant="info">Shift {{ sale.shift.id }}</Badge>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="rounded-xl border border-line bg-surface-muted/50 p-3">
                            <p class="text-xs text-ink-muted">Customer</p>
                            <p class="mt-1 flex items-center gap-1.5 text-sm font-semibold text-ink">
                                <UserRound class="h-3.5 w-3.5 text-ink-soft" />
                                {{ sale.customer?.name || 'Walk-in' }}
                            </p>
                            <p v-if="sale.customer?.phone" class="mt-0.5 text-xs text-ink-muted">{{ sale.customer.phone }}</p>
                        </div>
                        <div class="rounded-xl border border-line bg-surface-muted/50 p-3">
                            <p class="text-xs text-ink-muted">Cashier</p>
                            <p class="mt-1 text-sm font-semibold text-ink">{{ sale.cashier || '—' }}</p>
                        </div>
                        <div class="rounded-xl border border-line bg-surface-muted/50 p-3">
                            <p class="text-xs text-ink-muted">Sale time</p>
                            <p class="mt-1 text-sm font-semibold text-ink">{{ dateTime(sale.sale_date) }}</p>
                        </div>
                    </div>

                    <div class="mt-4 table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th class="text-right">Qty</th>
                                    <th class="text-right">Unit price</th>
                                    <th class="text-right">Discount</th>
                                    <th class="text-right">Tax</th>
                                    <th class="text-right">Line total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="item in sale.items" :key="item.id">
                                    <td>
                                        <p class="font-medium text-ink">{{ item.product }}</p>
                                        <p class="text-xs text-ink-muted">
                                            {{ item.sku }}
                                            <span v-if="item.returned_quantity > 0" class="ml-1 text-amber-600 dark:text-amber-400">· {{ number(item.returned_quantity, 3) }} returned</span>
                                        </p>
                                    </td>
                                    <td class="text-right">{{ number(item.quantity, 3) }} {{ item.unit }}</td>
                                    <td class="text-right">{{ money(item.unit_price) }}</td>
                                    <td class="text-right text-ink-muted">{{ money(item.discount_amount) }}</td>
                                    <td class="text-right text-ink-muted">{{ money(item.tax_amount) }}</td>
                                    <td class="text-right font-semibold">{{ money(item.line_total) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4 flex justify-end">
                        <dl class="w-full max-w-xs space-y-1.5 text-sm">
                            <div class="flex justify-between text-ink-muted"><dt>Subtotal</dt><dd>{{ money(sale.subtotal) }}</dd></div>
                            <div v-if="sale.item_discount > 0" class="flex justify-between text-ink-muted"><dt>Item discounts</dt><dd>−{{ money(sale.item_discount) }}</dd></div>
                            <div v-if="sale.order_discount > 0" class="flex justify-between text-ink-muted"><dt>Order discount</dt><dd>−{{ money(sale.order_discount) }}</dd></div>
                            <div class="flex justify-between text-ink-muted"><dt>Tax</dt><dd>{{ money(sale.tax_amount) }}</dd></div>
                            <div class="flex justify-between border-t border-line pt-2 font-display text-lg font-bold text-ink"><dt>Total</dt><dd>{{ money(sale.total_amount) }}</dd></div>
                            <div class="flex justify-between text-ink-muted"><dt>Paid</dt><dd>{{ money(sale.paid_amount) }}</dd></div>
                            <div v-if="sale.change_amount > 0" class="flex justify-between text-ink-muted"><dt>Change given</dt><dd>{{ money(sale.change_amount) }}</dd></div>
                            <div class="flex justify-between font-semibold" :class="sale.due_amount > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-ink'">
                                <dt>Due</dt><dd>{{ money(sale.due_amount) }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div v-if="sale.notes" class="mt-4 rounded-lg border border-line bg-surface-muted/50 p-3 text-sm text-ink-muted">
                        <p class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Notes</p>
                        <p class="mt-1 whitespace-pre-line">{{ sale.notes }}</p>
                    </div>
                </Card>

                <Card title="Payments" description="Amounts actually applied to this invoice." :padded="false">
                    <div v-if="sale.payments.length" class="divide-y divide-line">
                        <div v-for="payment in sale.payments" :key="payment.id" class="flex items-center justify-between gap-3 px-5 py-3">
                            <div class="flex items-center gap-3">
                                <div class="flex h-9 w-9 items-center justify-center rounded-lg" :class="payment.is_cash ? 'bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300' : 'bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-300'">
                                    <Banknote v-if="payment.is_cash" class="h-4 w-4" />
                                    <CreditCard v-else class="h-4 w-4" />
                                </div>
                                <div>
                                    <p class="text-sm font-medium text-ink">{{ payment.method || 'Payment' }}</p>
                                    <p class="text-xs text-ink-muted">{{ dateTime(payment.paid_at) }}<template v-if="payment.reference"> · Ref {{ payment.reference }}</template></p>
                                </div>
                            </div>
                            <span class="font-semibold text-ink">{{ money(payment.amount) }}</span>
                        </div>
                    </div>
                    <EmptyState v-else :icon="Banknote" title="No payments recorded" description="This sale is fully unpaid or was voided before payment." />
                </Card>
            </div>

            <div class="space-y-5">
                <Card title="Receipt & documents">
                    <div class="space-y-2">
                        <Button v-if="canReprint" variant="secondary" block @click="openThermal">
                            <template #icon><Printer class="h-4 w-4" /></template>
                            Print thermal receipt
                        </Button>
                        <Button v-if="canReprint" variant="secondary" block @click="openA4">
                            <template #icon><FileText class="h-4 w-4" /></template>
                            Print A4 invoice
                        </Button>
                        <Button v-if="canReturn && sale.status === 'completed'" variant="secondary" block :href="route('returns.create', { sale: sale.id })">
                            <template #icon><RotateCcw class="h-4 w-4" /></template>
                            Process a return
                        </Button>
                    </div>
                    <p class="mt-3 text-xs text-ink-muted">Receipts use the configured business details, tax settings and paper width from Settings.</p>
                </Card>

                <Card title="Returns on this sale">
                    <div v-if="sale.returns.length" class="space-y-3">
                        <a
                            v-for="item in sale.returns"
                            :key="item.id"
                            :href="route('returns.show', item.id)"
                            class="flex items-center justify-between gap-3 rounded-lg border border-line px-3 py-2.5 text-sm transition hover:bg-surface-muted"
                        >
                            <div>
                                <p class="font-semibold text-brand-700 dark:text-brand-400">{{ item.return_no }}</p>
                                <p class="text-xs text-ink-muted">{{ dateTime(item.returned_at) }}</p>
                            </div>
                            <div class="text-right">
                                <p class="font-semibold text-ink">{{ money(item.refund_amount) }}</p>
                                <Badge variant="success" dot>{{ item.status }}</Badge>
                            </div>
                        </a>
                    </div>
                    <EmptyState v-else :icon="RotateCcw" title="No returns" description="Returned goods for this invoice will be listed here." />
                </Card>

                <Card title="Store context">
                    <div class="flex items-start gap-2.5 text-sm text-ink-muted">
                        <Store class="mt-0.5 h-4 w-4 shrink-0 text-ink-soft" />
                        <p>All monetary values are stored as decimals. Stock, cash and customer balances were updated in the same database transaction as this sale.</p>
                    </div>
                </Card>
            </div>
        </div>

        <Modal :show="voidOpen" title="Void this sale?" description="Stock will be restored and any cash received will be deducted from the open shift. This cannot be undone." @close="voidOpen = false">
            <div class="space-y-4 p-5">
                <div class="rounded-lg bg-rose-50 px-3 py-2.5 text-sm text-rose-700 dark:bg-rose-500/10 dark:text-rose-300">
                    Only completed sales without returns can be voided. Use the returns module when goods have already been returned.
                </div>
                <label class="block">
                    <span class="field-label">Reason (recommended)</span>
                    <textarea v-model="voidReason" rows="3" class="field" placeholder="Why is this sale being voided?" maxlength="500"></textarea>
                </label>
            </div>
            <template #footer>
                <Button variant="secondary" @click="voidOpen = false">Cancel</Button>
                <Button variant="danger" :loading="voiding" @click="submitVoid">Void sale</Button>
            </template>
        </Modal>

        <iframe
            v-if="printReceipt && canReprint"
            :src="route('sales.receipt', { sale: sale.id, format: 'thermal' })"
            class="hidden"
            title="Receipt print frame"
            @load="printOnLoad"
        />
    </AppLayout>
</template>
