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
    CreditCard,
    HandCoins,
    Mail,
    MapPin,
    Pencil,
    Phone,
    ReceiptText,
    RotateCcw,
    ShieldCheck,
    UserRound,
    Wallet,
} from 'lucide-vue-next';

const props = defineProps({
    customer: { type: Object, required: true },
    stats: { type: Object, default: () => ({}) },
    sales: { type: Array, default: () => [] },
    payments: { type: Array, default: () => [] },
    returns: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
    canPay: { type: Boolean, default: false },
});

const { money, dateTime } = useFormat();

const showEdit = ref(false);
const editForm = useForm({
    name: '',
    phone: '',
    email: '',
    address: '',
    opening_balance: 0,
    credit_limit: 0,
    notes: '',
    is_active: true,
});

function openEdit() {
    editForm.clearErrors();
    editForm.name = props.customer.name || '';
    editForm.phone = props.customer.phone || '';
    editForm.email = props.customer.email || '';
    editForm.address = props.customer.address || '';
    editForm.opening_balance = props.customer.opening_balance ?? 0;
    editForm.credit_limit = props.customer.credit_limit ?? 0;
    editForm.notes = props.customer.notes || '';
    editForm.is_active = props.customer.is_active;
    showEdit.value = true;
}

function submitEdit() {
    editForm.put(route('customers.update', props.customer.id), {
        preserveScroll: true,
        onSuccess: () => (showEdit.value = false),
    });
}

function toggle() {
    router.patch(route('customers.toggle', props.customer.id), {}, { preserveScroll: true });
}

const showPay = ref(false);
const payForm = useForm({ amount: '', payment_method_id: '', sale_id: '', reference: '', notes: '' });

function openPay() {
    payForm.reset();
    payForm.clearErrors();
    payForm.amount = Number(props.stats.outstanding) > 0 ? Number(props.stats.outstanding).toFixed(2) : '';
    showPay.value = true;
}

function submitPay() {
    payForm.post(route('customers.payments.store', props.customer.id), {
        preserveScroll: true,
        onSuccess: () => (showPay.value = false),
    });
}

const methodOptions = computed(() => props.paymentMethods.map((method) => ({ value: method.id, label: method.name })));

const saleStatusVariant = (status) => ({ completed: 'success', voided: 'danger', held: 'warning' }[status] || 'neutral');
const paymentVariant = (status) => ({ paid: 'success', partial: 'warning', unpaid: 'danger' }[status] || 'neutral');
</script>

<template>
    <Head :title="customer.name" />
    <AppLayout>
        <PageHeader :title="customer.name" subtitle="Customer account and credit history" :breadcrumbs="[{ label: 'Customers', href: route('customers.index') }, { label: customer.name }]">
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('customers.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    All customers
                </Button>
                <Button v-if="canManage" variant="secondary" size="sm" @click="openEdit">
                    <template #icon><Pencil class="h-4 w-4" /></template>
                    Edit
                </Button>
                <Button v-if="canManage" variant="secondary" size="sm" @click="toggle">
                    {{ customer.is_active ? 'Disable' : 'Enable' }}
                </Button>
                <Button v-if="canPay && stats.outstanding > 0" size="sm" @click="openPay">
                    <template #icon><CreditCard class="h-4 w-4" /></template>
                    Receive payment
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Outstanding balance</p>
                <p class="mt-2 font-display text-2xl font-bold" :class="stats.outstanding > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-ink'">{{ money(stats.outstanding) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Available credit</p>
                <p class="mt-2 font-display text-2xl font-bold" :class="stats.available_credit < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-ink'">{{ money(stats.available_credit) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Lifetime spend</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(stats.total_spent) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Transactions</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ stats.transactions }}</p>
            </div>
        </div>

        <div class="mt-5 grid gap-5 xl:grid-cols-3">
            <Card title="Profile & credit">
                <dl class="space-y-3 text-sm">
                    <div class="flex items-start gap-3">
                        <Phone class="mt-0.5 h-4 w-4 text-ink-soft" />
                        <div>
                            <dt class="text-xs text-ink-muted">Phone</dt>
                            <dd class="font-medium text-ink">{{ customer.phone || '—' }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <Mail class="mt-0.5 h-4 w-4 text-ink-soft" />
                        <div>
                            <dt class="text-xs text-ink-muted">Email</dt>
                            <dd class="font-medium text-ink">{{ customer.email || '—' }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <MapPin class="mt-0.5 h-4 w-4 text-ink-soft" />
                        <div>
                            <dt class="text-xs text-ink-muted">Address</dt>
                            <dd class="font-medium text-ink">{{ customer.address || '—' }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <ShieldCheck class="mt-0.5 h-4 w-4 text-ink-soft" />
                        <div>
                            <dt class="text-xs text-ink-muted">Credit limit</dt>
                            <dd class="font-medium text-ink">{{ money(customer.credit_limit) }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <Wallet class="mt-0.5 h-4 w-4 text-ink-soft" />
                        <div>
                            <dt class="text-xs text-ink-muted">Opening balance</dt>
                            <dd class="font-medium text-ink">{{ money(customer.opening_balance) }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <UserRound class="mt-0.5 h-4 w-4 text-ink-soft" />
                        <div>
                            <dt class="text-xs text-ink-muted">Status</dt>
                            <dd class="mt-1"><Badge :variant="customer.is_active ? 'success' : 'neutral'" dot>{{ customer.is_active ? 'Active' : 'Inactive' }}</Badge></dd>
                        </div>
                    </div>
                </dl>
                <div v-if="customer.notes" class="mt-5 rounded-xl border border-line bg-surface-muted p-3 text-sm text-ink-muted">
                    <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-ink-soft">Notes</p>
                    {{ customer.notes }}
                </div>
            </Card>

            <Card class="xl:col-span-2" :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <ReceiptText class="h-4 w-4 text-ink-muted" /> Recent sales
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Latest transactions from this customer.</p>
                    </div>
                </template>

                <div v-if="sales.length" class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th>Date</th>
                                <th class="text-right">Total</th>
                                <th class="text-right">Due</th>
                                <th>Payment</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="sale in sales" :key="sale.id">
                                <td>
                                    <Link :href="route('sales.show', sale.id)" class="font-semibold text-ink hover:text-brand-700">{{ sale.invoice_no }}</Link>
                                </td>
                                <td class="text-xs text-ink-muted">{{ dateTime(sale.sale_date) }}</td>
                                <td class="text-right">{{ money(sale.total_amount) }}</td>
                                <td class="text-right">{{ money(sale.due_amount) }}</td>
                                <td><Badge :variant="paymentVariant(sale.payment_status)">{{ sale.payment_status }}</Badge></td>
                                <td><Badge :variant="saleStatusVariant(sale.status)">{{ sale.status }}</Badge></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="ReceiptText" title="No sales yet" description="Sales to this customer will appear here." />
            </Card>
        </div>

        <div class="mt-5 grid gap-5 xl:grid-cols-2">
            <Card :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <HandCoins class="h-4 w-4 text-ink-muted" /> Payments received
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Account payments recorded against this customer.</p>
                    </div>
                </template>
                <div v-if="payments.length" class="divide-y divide-line">
                    <div v-for="payment in payments" :key="payment.id" class="flex items-start justify-between gap-3 px-4 py-3">
                        <div>
                            <p class="text-sm font-semibold text-ink">{{ money(payment.amount) }}</p>
                            <p class="text-xs text-ink-muted">{{ payment.reference || 'No reference' }} · {{ dateTime(payment.paid_at) }}</p>
                            <p v-if="payment.notes" class="mt-0.5 text-xs text-ink-muted">{{ payment.notes }}</p>
                        </div>
                    </div>
                </div>
                <EmptyState v-else :icon="HandCoins" title="No payments recorded" description="Customer payments will appear here." />
            </Card>

            <Card :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <RotateCcw class="h-4 w-4 text-ink-muted" /> Returns
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Returns processed for this customer.</p>
                    </div>
                </template>
                <div v-if="returns.length" class="divide-y divide-line">
                    <div v-for="item in returns" :key="item.id" class="flex items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <Link :href="route('returns.show', item.id)" class="text-sm font-semibold text-ink hover:text-brand-700">{{ item.return_no }}</Link>
                            <p class="text-xs text-ink-muted">{{ dateTime(item.returned_at) }}</p>
                        </div>
                        <p class="text-sm font-semibold text-ink">{{ money(item.refund_amount) }}</p>
                    </div>
                </div>
                <EmptyState v-else :icon="RotateCcw" title="No returns" description="Returns from this customer will appear here." />
            </Card>
        </div>

        <Modal :show="showEdit" title="Edit customer" max-width="lg" @close="showEdit = false">
            <form class="space-y-4 p-5" @submit.prevent="submitEdit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Input v-model="editForm.name" label="Customer name" :error="editForm.errors.name" required />
                    <Input v-model="editForm.phone" label="Phone" :error="editForm.errors.phone" />
                    <Input v-model="editForm.email" type="email" label="Email" :error="editForm.errors.email" />
                    <Input v-model="editForm.opening_balance" type="number" step="0.01" label="Opening balance" :error="editForm.errors.opening_balance" />
                </div>
                <Textarea v-model="editForm.address" label="Address" :error="editForm.errors.address" :rows="2" />
                <Input v-model="editForm.credit_limit" type="number" step="0.01" min="0" label="Credit limit" :error="editForm.errors.credit_limit" />
                <Textarea v-model="editForm.notes" label="Notes" :error="editForm.errors.notes" :rows="2" />
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input v-model="editForm.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                    Active customer
                </label>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="showEdit = false">Cancel</Button>
                    <Button type="submit" :loading="editForm.processing">Save changes</Button>
                </div>
            </form>
        </Modal>

        <Modal :show="showPay" title="Receive customer payment" :description="`Outstanding balance: ${money(stats.outstanding)}`" max-width="md" @close="showPay = false">
            <form class="space-y-4 p-5" @submit.prevent="submitPay">
                <Input v-model="payForm.amount" type="number" step="0.01" min="0.01" :max="stats.outstanding" label="Amount" :error="payForm.errors.amount" required autofocus />
                <div>
                    <label class="field-label" for="show-customer-method">Payment method</label>
                    <select id="show-customer-method" v-model="payForm.payment_method_id" class="field">
                        <option value="">Select method</option>
                        <option v-for="method in methodOptions" :key="method.value" :value="method.value">{{ method.label }}</option>
                    </select>
                    <p v-if="payForm.errors.payment_method_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ payForm.errors.payment_method_id }}</p>
                </div>
                <div>
                    <label class="field-label" for="show-customer-sale">Apply to sale (optional)</label>
                    <select id="show-customer-sale" v-model="payForm.sale_id" class="field">
                        <option value="">General account payment</option>
                        <option v-for="sale in sales.filter((s) => Number(s.due_amount) > 0)" :key="sale.id" :value="sale.id">
                            {{ sale.invoice_no }} · due {{ money(sale.due_amount) }}
                        </option>
                    </select>
                    <p v-if="payForm.errors.sale_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ payForm.errors.sale_id }}</p>
                </div>
                <Input v-model="payForm.reference" label="Reference" :error="payForm.errors.reference" placeholder="Receipt / transaction reference" />
                <Textarea v-model="payForm.notes" label="Notes" :error="payForm.errors.notes" :rows="2" />
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="showPay = false">Cancel</Button>
                    <Button type="submit" :loading="payForm.processing">Record payment</Button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
