<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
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
    Banknote,
    Clock3,
    Lock,
    ReceiptText,
    RotateCcw,
    TrendingDown,
    Wallet,
} from 'lucide-vue-next';

const props = defineProps({
    shift: { type: Object, required: true },
    movements: { type: Array, default: () => [] },
    sales: { type: Array, default: () => [] },
    returns: { type: Array, default: () => [] },
    canClose: { type: Boolean, default: false },
    canPayout: { type: Boolean, default: false },
});

const { money, dateTime } = useFormat();

const closeOpen = ref(false);
const payoutOpen = ref(false);

const closeForm = useForm({
    actual_cash: props.shift.expected_cash ?? '',
    notes: props.shift.notes || '',
});

const payoutForm = useForm({ amount: '', description: '', payment_method_id: '' });

const movementVariants = {
    opening: 'info',
    sale: 'success',
    refund: 'warning',
    payout: 'danger',
    adjustment: 'brand',
};

function submitClose() {
    closeForm.post(route('shifts.close', props.shift.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeOpen.value = false;
        },
    });
}

function submitPayout() {
    payoutForm.post(route('shifts.payout', props.shift.id), {
        preserveScroll: true,
        onSuccess: () => {
            payoutOpen.value = false;
            payoutForm.reset();
        },
    });
}
</script>

<template>
    <Head :title="`Shift #${shift.id}`" />
    <AppLayout>
        <PageHeader
            :title="`Shift #${shift.id}`"
            :subtitle="`${shift.cashier || 'Cashier'} - opened ${dateTime(shift.opened_at)}`"
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('shifts.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    Shifts
                </Button>
                <Button v-if="canPayout" variant="secondary" size="sm" @click="payoutOpen = true">
                    <template #icon><TrendingDown class="h-4 w-4" /></template>
                    Cash payout
                </Button>
                <Button v-if="canClose" size="sm" @click="closeOpen = true">
                    <template #icon><Lock class="h-4 w-4" /></template>
                    Close shift
                </Button>
            </template>
        </PageHeader>

        <div class="mb-5 flex flex-wrap items-center gap-2">
            <Badge :variant="shift.status === 'open' ? 'success' : 'neutral'" dot>{{ shift.status }}</Badge>
            <Badge variant="info">Opened {{ dateTime(shift.opened_at) }}</Badge>
            <Badge v-if="shift.closed_at" variant="neutral">Closed {{ dateTime(shift.closed_at) }}</Badge>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Opening cash</p>
                <p class="mt-2 font-display text-xl font-bold text-ink">{{ money(shift.opening_cash) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Cash sales</p>
                <p class="mt-2 font-display text-xl font-bold text-emerald-600 dark:text-emerald-400">{{ money(shift.cash_sales) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Refunds / payouts</p>
                <p class="mt-2 font-display text-xl font-bold text-rose-600 dark:text-rose-400">{{ money(shift.cash_refunds) }} / {{ money(shift.cash_payouts) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Expected cash</p>
                <p class="mt-2 font-display text-xl font-bold text-ink">{{ money(shift.expected_cash) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Actual / difference</p>
                <p class="mt-2 font-display text-xl font-bold" :class="shift.difference === null ? 'text-ink' : shift.difference < 0 ? 'text-rose-600' : 'text-emerald-600'">
                    {{ shift.actual_cash === null ? '-' : money(shift.actual_cash) }}
                    <span v-if="shift.difference !== null" class="text-sm font-semibold">({{ money(shift.difference) }})</span>
                </p>
            </div>
        </div>

        <div class="mt-5 grid gap-5 xl:grid-cols-3">
            <Card class="xl:col-span-2" title="Cash movement ledger" description="Every cash event recorded against this shift." :padded="false">
                <div v-if="movements.length" class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Description</th>
                                <th>Method</th>
                                <th class="text-right">Amount</th>
                                <th class="text-right">Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="movement in movements" :key="movement.id">
                                <td><Badge :variant="movementVariants[movement.type] || 'neutral'">{{ movement.type }}</Badge></td>
                                <td class="text-ink-muted">{{ movement.description || '-' }}</td>
                                <td class="text-ink-muted">{{ movement.method || '-' }}</td>
                                <td class="text-right font-semibold" :class="movement.amount < 0 ? 'text-rose-600' : 'text-emerald-600'">
                                    {{ money(movement.amount) }}
                                </td>
                                <td class="text-right text-xs text-ink-muted">{{ dateTime(movement.created_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="Wallet" title="No cash movements" description="Opening float and cash transactions will appear here." />
            </Card>

            <div class="space-y-5">
                <Card title="Shift totals">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-ink-muted">Total sales</dt><dd class="font-semibold">{{ money(shift.total_sales) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-muted">Cash sales</dt><dd>{{ money(shift.cash_sales) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-muted">Cash refunds</dt><dd>{{ money(shift.cash_refunds) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-muted">Cash payouts</dt><dd>{{ money(shift.cash_payouts) }}</dd></div>
                        <div class="flex justify-between border-t border-line pt-2 font-semibold"><dt>Expected cash</dt><dd>{{ money(shift.expected_cash) }}</dd></div>
                    </dl>
                    <div v-if="shift.notes" class="mt-4 rounded-lg bg-surface-muted/60 p-3 text-sm text-ink-muted">{{ shift.notes }}</div>
                </Card>

                <Card title="Quick actions">
                    <div class="space-y-2">
                        <Button v-if="canPayout" variant="secondary" block @click="payoutOpen = true">Record cash payout</Button>
                        <Button v-if="canClose" block @click="closeOpen = true">Close and count drawer</Button>
                        <Button variant="secondary" block :href="route('pos.index')">
                            <template #icon><ReceiptText class="h-4 w-4" /></template>
                            Open POS
                        </Button>
                    </div>
                </Card>
            </div>
        </div>

        <div class="mt-5 grid gap-5 lg:grid-cols-2">
            <Card title="Sales in this shift" :padded="false">
                <div v-if="sales.length" class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>Invoice</th><th>Status</th><th class="text-right">Total</th><th class="text-right">Time</th></tr></thead>
                        <tbody>
                            <tr v-for="sale in sales" :key="sale.id">
                                <td><Link :href="route('sales.show', sale.id)" class="font-semibold text-brand-700 hover:underline dark:text-brand-400">{{ sale.invoice_no }}</Link></td>
                                <td><Badge :variant="sale.payment_status === 'paid' ? 'success' : sale.payment_status === 'partial' ? 'warning' : 'danger'">{{ sale.payment_status }}</Badge></td>
                                <td class="text-right font-semibold">{{ money(sale.total_amount) }}</td>
                                <td class="text-right text-xs text-ink-muted">{{ dateTime(sale.sale_date) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="ReceiptText" title="No sales in this shift" description="Completed sales will be listed here." />
            </Card>

            <Card title="Returns in this shift" :padded="false">
                <div v-if="returns.length" class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>Return</th><th class="text-right">Refund</th><th class="text-right">Time</th></tr></thead>
                        <tbody>
                            <tr v-for="item in returns" :key="item.id">
                                <td><Link :href="route('returns.show', item.id)" class="font-semibold text-brand-700 hover:underline dark:text-brand-400">{{ item.return_no }}</Link></td>
                                <td class="text-right font-semibold">{{ money(item.refund_amount) }}</td>
                                <td class="text-right text-xs text-ink-muted">{{ dateTime(item.returned_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="RotateCcw" title="No returns in this shift" description="Cash refunds are deducted from expected cash." />
            </Card>
        </div>

        <Modal :show="closeOpen" title="Close cash shift" description="Count the drawer and enter the actual cash. Variance is saved permanently." @close="closeOpen = false">
            <form class="space-y-4 p-5" @submit.prevent="submitClose">
                <div class="rounded-lg bg-surface-muted/60 p-3 text-sm">
                    <div class="flex justify-between"><span class="text-ink-muted">Expected cash</span><span class="font-semibold">{{ money(shift.expected_cash) }}</span></div>
                </div>
                <Input v-model="closeForm.actual_cash" type="number" step="0.01" min="0" label="Actual cash counted" :error="closeForm.errors.actual_cash" required>
                    <template #prefix><Banknote class="h-4 w-4" /></template>
                </Input>
                <Textarea v-model="closeForm.notes" label="Closing notes" :error="closeForm.errors.notes" :rows="3" placeholder="Explain any variance or handover notes" />
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="closeOpen = false">Cancel</Button>
                    <Button type="submit" :loading="closeForm.processing">Close shift</Button>
                </div>
            </form>
        </Modal>

        <Modal :show="payoutOpen" title="Record cash payout" description="Payouts reduce expected cash. Use this for petty cash, suppliers or other cash out." @close="payoutOpen = false">
            <form class="space-y-4 p-5" @submit.prevent="submitPayout">
                <Input v-model="payoutForm.amount" type="number" step="0.01" min="0.01" label="Amount" :error="payoutForm.errors.amount" required>
                    <template #prefix><TrendingDown class="h-4 w-4" /></template>
                </Input>
                <Input v-model="payoutForm.description" label="Description" :error="payoutForm.errors.description" required placeholder="e.g. Petty cash for cleaning supplies" />
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="payoutOpen = false">Cancel</Button>
                    <Button type="submit" :loading="payoutForm.processing">Record payout</Button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
