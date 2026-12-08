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
    Building2,
    CreditCard,
    HandCoins,
    Mail,
    MapPin,
    Pencil,
    Phone,
    RotateCcw,
    ShoppingCart,
    Truck,
} from 'lucide-vue-next';

const props = defineProps({
    supplier: { type: Object, required: true },
    purchases: { type: Array, default: () => [] },
    payments: { type: Array, default: () => [] },
    returns: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
    canPay: { type: Boolean, default: false },
});

const { money, date, dateTime } = useFormat();

const statPurchases = computed(() => props.purchases.reduce((sum, purchase) => sum + Number(purchase.total_amount), 0));
const statPayments = computed(() => props.payments.reduce((sum, payment) => sum + Number(payment.amount), 0));

const showEdit = ref(false);
const editForm = useForm({
    name: '',
    company_name: '',
    phone: '',
    email: '',
    address: '',
    opening_balance: 0,
    notes: '',
    is_active: true,
});

function openEdit() {
    editForm.clearErrors();
    editForm.name = props.supplier.name || '';
    editForm.company_name = props.supplier.company_name || '';
    editForm.phone = props.supplier.phone || '';
    editForm.email = props.supplier.email || '';
    editForm.address = props.supplier.address || '';
    editForm.opening_balance = props.supplier.opening_balance ?? 0;
    editForm.notes = props.supplier.notes || '';
    editForm.is_active = props.supplier.is_active;
    showEdit.value = true;
}

function submitEdit() {
    editForm.put(route('suppliers.update', props.supplier.id), {
        preserveScroll: true,
        onSuccess: () => (showEdit.value = false),
    });
}

function toggle() {
    router.patch(route('suppliers.toggle', props.supplier.id), {}, { preserveScroll: true });
}

const showPay = ref(false);
const payForm = useForm({ amount: '', payment_method_id: '', reference: '' });

function openPay() {
    payForm.reset();
    payForm.clearErrors();
    payForm.amount = Number(props.supplier.payable) > 0 ? Number(props.supplier.payable).toFixed(2) : '';
    showPay.value = true;
}

function submitPay() {
    payForm.post(route('suppliers.payments.store', props.supplier.id), {
        preserveScroll: true,
        onSuccess: () => (showPay.value = false),
    });
}

const methodOptions = computed(() => props.paymentMethods.map((method) => ({ value: method.id, label: method.name })));

const purchaseStatusVariant = (status) => ({ draft: 'neutral', received: 'success', cancelled: 'danger' }[status] || 'neutral');
const paymentVariant = (status) => ({ paid: 'success', partial: 'warning', unpaid: 'danger' }[status] || 'neutral');
</script>

<template>
    <Head :title="supplier.name" />
    <AppLayout>
        <PageHeader :title="supplier.name" :subtitle="supplier.company_name || 'Supplier account'" :breadcrumbs="[{ label: 'Suppliers', href: route('suppliers.index') }, { label: supplier.name }]">
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('suppliers.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    All suppliers
                </Button>
                <Button v-if="canManage" variant="secondary" size="sm" @click="openEdit">
                    <template #icon><Pencil class="h-4 w-4" /></template>
                    Edit
                </Button>
                <Button v-if="canManage" variant="secondary" size="sm" @click="toggle">
                    {{ supplier.is_active ? 'Disable' : 'Enable' }}
                </Button>
                <Button v-if="canPay && supplier.payable > 0" size="sm" @click="openPay">
                    <template #icon><CreditCard class="h-4 w-4" /></template>
                    Record payment
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Outstanding payable</p>
                <p class="mt-2 font-display text-2xl font-bold" :class="supplier.payable > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-ink'">
                    {{ money(supplier.payable) }}
                </p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Opening balance</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(supplier.opening_balance) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Purchases (recent)</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(statPurchases) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Payments (recent)</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(statPayments) }}</p>
            </div>
        </div>

        <div class="mt-5 grid gap-5 xl:grid-cols-3">
            <Card title="Contact & details">
                <dl class="space-y-3 text-sm">
                    <div class="flex items-start gap-3">
                        <Phone class="mt-0.5 h-4 w-4 text-ink-soft" />
                        <div>
                            <dt class="text-xs text-ink-muted">Phone</dt>
                            <dd class="font-medium text-ink">{{ supplier.phone || '—' }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <Mail class="mt-0.5 h-4 w-4 text-ink-soft" />
                        <div>
                            <dt class="text-xs text-ink-muted">Email</dt>
                            <dd class="font-medium text-ink">{{ supplier.email || '—' }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <MapPin class="mt-0.5 h-4 w-4 text-ink-soft" />
                        <div>
                            <dt class="text-xs text-ink-muted">Address</dt>
                            <dd class="font-medium text-ink">{{ supplier.address || '—' }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <Building2 class="mt-0.5 h-4 w-4 text-ink-soft" />
                        <div>
                            <dt class="text-xs text-ink-muted">Status</dt>
                            <dd class="mt-1">
                                <Badge :variant="supplier.is_active ? 'success' : 'neutral'" dot>{{ supplier.is_active ? 'Active' : 'Inactive' }}</Badge>
                            </dd>
                        </div>
                    </div>
                </dl>
                <div v-if="supplier.notes" class="mt-5 rounded-xl border border-line bg-surface-muted p-3 text-sm text-ink-muted">
                    <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-ink-soft">Notes</p>
                    {{ supplier.notes }}
                </div>
            </Card>

            <Card class="xl:col-span-2" :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <ShoppingCart class="h-4 w-4 text-ink-muted" /> Recent purchases
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Latest stock received from this supplier.</p>
                    </div>
                </template>

                <div v-if="purchases.length" class="table-wrap">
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
                            <tr v-for="purchase in purchases" :key="purchase.id">
                                <td>
                                    <Link :href="route('purchases.show', purchase.id)" class="font-semibold text-ink hover:text-brand-700">
                                        {{ purchase.invoice_no || `#${purchase.id}` }}
                                    </Link>
                                </td>
                                <td class="text-xs text-ink-muted">{{ date(purchase.purchase_date) }}</td>
                                <td class="text-right">{{ money(purchase.total_amount) }}</td>
                                <td class="text-right">{{ money(purchase.due_amount) }}</td>
                                <td><Badge :variant="paymentVariant(purchase.payment_status)">{{ purchase.payment_status }}</Badge></td>
                                <td><Badge :variant="purchaseStatusVariant(purchase.status)">{{ purchase.status }}</Badge></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="Truck" title="No purchases yet" description="Purchases from this supplier will appear here." />
            </Card>
        </div>

        <div class="mt-5 grid gap-5 xl:grid-cols-2">
            <Card :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <HandCoins class="h-4 w-4 text-ink-muted" /> Payments
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Recent payments made to this supplier.</p>
                    </div>
                </template>
                <div v-if="payments.length" class="divide-y divide-line">
                    <div v-for="payment in payments" :key="payment.id" class="flex items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <p class="text-sm font-semibold text-ink">{{ money(payment.amount) }}</p>
                            <p class="text-xs text-ink-muted">{{ payment.reference || 'No reference' }} · {{ dateTime(payment.paid_at) }}</p>
                        </div>
                    </div>
                </div>
                <EmptyState v-else :icon="HandCoins" title="No payments recorded" description="Supplier payments will appear here." />
            </Card>

            <Card :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <RotateCcw class="h-4 w-4 text-ink-muted" /> Purchase returns
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Stock returned to this supplier.</p>
                    </div>
                </template>
                <div v-if="returns.length" class="divide-y divide-line">
                    <div v-for="item in returns" :key="item.id" class="flex items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <Link :href="route('purchase-returns.show', item.id)" class="text-sm font-semibold text-ink hover:text-brand-700">{{ item.return_no || `#${item.id}` }}</Link>
                            <p class="text-xs text-ink-muted">{{ dateTime(item.returned_at) }}</p>
                        </div>
                        <p class="text-sm font-semibold text-ink">{{ money(item.total_amount) }}</p>
                    </div>
                </div>
                <EmptyState v-else :icon="RotateCcw" title="No returns" description="Purchase returns to this supplier will appear here." />
            </Card>
        </div>

        <Modal :show="showEdit" title="Edit supplier" max-width="lg" @close="showEdit = false">
            <form class="space-y-4 p-5" @submit.prevent="submitEdit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Input v-model="editForm.name" label="Supplier name" :error="editForm.errors.name" required />
                    <Input v-model="editForm.company_name" label="Company name" :error="editForm.errors.company_name" />
                    <Input v-model="editForm.phone" label="Phone" :error="editForm.errors.phone" />
                    <Input v-model="editForm.email" type="email" label="Email" :error="editForm.errors.email" />
                </div>
                <Textarea v-model="editForm.address" label="Address" :error="editForm.errors.address" :rows="2" />
                <Input v-model="editForm.opening_balance" type="number" step="0.01" label="Opening balance" :error="editForm.errors.opening_balance" />
                <Textarea v-model="editForm.notes" label="Notes" :error="editForm.errors.notes" :rows="2" />
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input v-model="editForm.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                    Active supplier
                </label>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="showEdit = false">Cancel</Button>
                    <Button type="submit" :loading="editForm.processing">Save changes</Button>
                </div>
            </form>
        </Modal>

        <Modal :show="showPay" title="Record supplier payment" :description="`Outstanding payable: ${money(supplier.payable)}`" max-width="md" @close="showPay = false">
            <form class="space-y-4 p-5" @submit.prevent="submitPay">
                <Input v-model="payForm.amount" type="number" step="0.01" min="0.01" :max="supplier.payable" label="Amount" :error="payForm.errors.amount" required autofocus />
                <div>
                    <label class="field-label" for="show-supplier-method">Payment method</label>
                    <select id="show-supplier-method" v-model="payForm.payment_method_id" class="field">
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
    </AppLayout>
</template>
