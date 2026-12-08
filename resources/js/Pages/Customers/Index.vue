<script setup>
import { computed, ref, watch } from 'vue';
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
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useDebounce, useFormat } from '@/lib/format';
import {
    CreditCard,
    HandCoins,
    Mail,
    Pencil,
    Phone,
    Plus,
    Search,
    Trash2,
    UserRound,
    Users,
    Wallet,
} from 'lucide-vue-next';

const props = defineProps({
    customers: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    paymentMethods: { type: Array, default: () => [] },
    permissions: { type: Object, default: () => ({ manage: false, pay: false }) },
    creditEnabled: { type: Boolean, default: false },
});

const { money } = useFormat();

const search = ref(props.filters.search || '');
const status = ref(props.filters.status || '');

function applyFilters() {
    router.get(
        route('customers.index'),
        {
            search: search.value || undefined,
            status: status.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(search, useDebounce(() => applyFilters(), 300));
watch(status, () => applyFilters());

const pageOutstanding = computed(() => props.customers.data.reduce((sum, customer) => sum + Number(customer.outstanding), 0));
const withDue = computed(() => props.customers.data.filter((customer) => Number(customer.outstanding) > 0.009).length);

const showModal = ref(false);
const editing = ref(null);
const form = useForm({
    name: '',
    phone: '',
    email: '',
    address: '',
    opening_balance: 0,
    credit_limit: 0,
    notes: '',
    is_active: true,
});

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.is_active = true;
    showModal.value = true;
}

function openEdit(customer) {
    editing.value = customer;
    form.clearErrors();
    form.name = customer.name || '';
    form.phone = customer.phone || '';
    form.email = customer.email || '';
    form.address = customer.address || '';
    form.opening_balance = customer.opening_balance ?? 0;
    form.credit_limit = customer.credit_limit ?? 0;
    form.notes = customer.notes || '';
    form.is_active = customer.is_active;
    showModal.value = true;
}

function closeModal() {
    showModal.value = false;
    editing.value = null;
    form.reset();
    form.clearErrors();
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => closeModal() };
    if (editing.value) {
        form.put(route('customers.update', editing.value.id), options);
    } else {
        form.post(route('customers.store'), options);
    }
}

function toggle(customer) {
    router.patch(route('customers.toggle', customer.id), {}, { preserveScroll: true });
}

const deleting = ref(null);
const deleteProcessing = ref(false);

function confirmDelete() {
    deleteProcessing.value = true;
    router.delete(route('customers.destroy', deleting.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleting.value = null;
        },
    });
}

const paying = ref(null);
const paymentForm = useForm({ amount: '', payment_method_id: '', reference: '', notes: '' });

function openPayment(customer) {
    paying.value = customer;
    paymentForm.reset();
    paymentForm.clearErrors();
    paymentForm.amount = Number(customer.outstanding) > 0 ? Number(customer.outstanding).toFixed(2) : '';
}

function submitPayment() {
    paymentForm.post(route('customers.payments.store', paying.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            paying.value = null;
            paymentForm.reset();
        },
    });
}

const methodOptions = computed(() => props.paymentMethods.map((method) => ({ value: method.id, label: method.name })));
</script>

<template>
    <Head title="Customers" />
    <AppLayout>
        <PageHeader
            title="Customers"
            subtitle="Manage customer accounts, credit limits and outstanding balances."
        >
            <template #actions>
                <Button v-if="permissions.manage" size="sm" @click="openCreate">
                    <template #icon><Plus class="h-4 w-4" /></template>
                    Add customer
                </Button>
            </template>
        </PageHeader>

        <div v-if="!creditEnabled" class="mb-4 rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-800 dark:border-sky-500/20 dark:bg-sky-500/10 dark:text-sky-200">
            Credit sales are disabled. Enable them in Settings → POS before recording due amounts at checkout.
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
                        <Users class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-sm text-ink-muted">Customers</p>
                        <p class="font-display text-xl font-bold text-ink">{{ customers.total }}</p>
                    </div>
                </div>
            </div>
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-300">
                        <Wallet class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-sm text-ink-muted">Outstanding on this page</p>
                        <p class="font-display text-xl font-bold text-ink">{{ money(pageOutstanding) }}</p>
                    </div>
                </div>
            </div>
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-300">
                        <HandCoins class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-sm text-ink-muted">With balance due</p>
                        <p class="font-display text-xl font-bold text-ink">{{ withDue }}</p>
                    </div>
                </div>
            </div>
        </div>

        <Card class="mt-5" :padded="false">
            <div class="flex flex-wrap items-center gap-3 border-b border-line px-4 py-3">
                <div class="relative w-full max-w-xs">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="search" type="search" class="field pl-9" placeholder="Search name, phone or email" aria-label="Search customers" />
                </div>
                <select v-model="status" class="field w-auto min-w-[10rem]" aria-label="Filter customer status">
                    <option value="">All customers</option>
                    <option value="due">With balance due</option>
                    <option value="inactive">Inactive only</option>
                </select>
                <p class="ml-auto text-xs text-ink-muted">{{ customers.total }} customers</p>
            </div>

            <div v-if="customers.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th class="text-right">Credit limit</th>
                            <th class="text-right">Outstanding</th>
                            <th class="text-right">Available credit</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="customer in customers.data" :key="customer.id">
                            <td>
                                <Link :href="route('customers.show', customer.id)" class="font-semibold text-ink hover:text-brand-700">
                                    {{ customer.name }}
                                </Link>
                                <p class="text-xs text-ink-muted">Opening {{ money(customer.opening_balance) }}</p>
                            </td>
                            <td>
                                <p class="flex items-center gap-1.5 text-xs text-ink-muted">
                                    <Phone class="h-3.5 w-3.5" /> {{ customer.phone || '—' }}
                                </p>
                                <p class="mt-0.5 flex items-center gap-1.5 text-xs text-ink-muted">
                                    <Mail class="h-3.5 w-3.5" /> {{ customer.email || '—' }}
                                </p>
                            </td>
                            <td class="text-right text-ink-muted">{{ money(customer.credit_limit) }}</td>
                            <td class="text-right font-semibold" :class="Number(customer.outstanding) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-ink'">
                                {{ money(customer.outstanding) }}
                            </td>
                            <td class="text-right" :class="Number(customer.available_credit) < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-ink-muted'">
                                {{ money(customer.available_credit) }}
                            </td>
                            <td>
                                <Badge :variant="customer.is_active ? 'success' : 'neutral'" dot>
                                    {{ customer.is_active ? 'Active' : 'Inactive' }}
                                </Badge>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <Button v-if="permissions.pay && Number(customer.outstanding) > 0" variant="ghost" size="xs" @click="openPayment(customer)">
                                        Receive
                                    </Button>
                                    <Button variant="ghost" size="xs" :href="route('customers.show', customer.id)">View</Button>
                                    <Button v-if="permissions.manage" variant="ghost" size="xs" @click="openEdit(customer)">
                                        <template #icon><Pencil class="h-3.5 w-3.5" /></template>
                                    </Button>
                                    <Button v-if="permissions.manage" variant="ghost" size="xs" @click="toggle(customer)">
                                        {{ customer.is_active ? 'Disable' : 'Enable' }}
                                    </Button>
                                    <Button v-if="permissions.manage" variant="danger-soft" size="xs" @click="deleting = customer">
                                        <template #icon><Trash2 class="h-3.5 w-3.5" /></template>
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-else
                :icon="UserRound"
                title="No customers found"
                :description="search || status ? 'Try a different search or filter.' : 'Add customers to track credit sales and balances.'"
            >
                <template v-if="permissions.manage && !search && !status" #action>
                    <Button size="sm" @click="openCreate">Add customer</Button>
                </template>
            </EmptyState>

            <Pagination :paginator="customers" />
        </Card>

        <Modal :show="showModal" :title="editing ? 'Edit customer' : 'New customer'" max-width="lg" @close="closeModal">
            <form class="space-y-4 p-5" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Input v-model="form.name" label="Customer name" :error="form.errors.name" required autofocus />
                    <Input v-model="form.phone" label="Phone" :error="form.errors.phone" placeholder="03xx xxxxxxx" />
                    <Input v-model="form.email" type="email" label="Email" :error="form.errors.email" placeholder="Optional" />
                    <Input v-model="form.opening_balance" type="number" step="0.01" label="Opening balance" :error="form.errors.opening_balance" hint="Positive means the customer owes you." />
                </div>
                <Textarea v-model="form.address" label="Address" :error="form.errors.address" :rows="2" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <Input v-model="form.credit_limit" type="number" step="0.01" min="0" label="Credit limit" :error="form.errors.credit_limit" hint="Maximum outstanding credit allowed." />
                </div>
                <Textarea v-model="form.notes" label="Notes" :error="form.errors.notes" :rows="2" />
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                    Active customer
                </label>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="closeModal">Cancel</Button>
                    <Button type="submit" :loading="form.processing">{{ editing ? 'Save changes' : 'Create customer' }}</Button>
                </div>
            </form>
        </Modal>

        <Modal :show="!!paying" title="Receive customer payment" :description="paying ? `Outstanding balance for ${paying.name}.` : ''" max-width="md" @close="paying = null">
            <form v-if="paying" class="space-y-4 p-5" @submit.prevent="submitPayment">
                <div class="rounded-xl border border-line bg-surface-muted p-3 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-ink-muted">Outstanding balance</span>
                        <span class="font-display text-lg font-bold text-ink">{{ money(paying.outstanding) }}</span>
                    </div>
                </div>
                <Input v-model="paymentForm.amount" type="number" step="0.01" min="0.01" :max="paying.outstanding" label="Amount" :error="paymentForm.errors.amount" required autofocus />
                <div>
                    <label class="field-label" for="customer-method">Payment method</label>
                    <select id="customer-method" v-model="paymentForm.payment_method_id" class="field">
                        <option value="">Select method</option>
                        <option v-for="method in methodOptions" :key="method.value" :value="method.value">{{ method.label }}</option>
                    </select>
                    <p v-if="paymentForm.errors.payment_method_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ paymentForm.errors.payment_method_id }}</p>
                </div>
                <Input v-model="paymentForm.reference" label="Reference" :error="paymentForm.errors.reference" placeholder="Receipt / transaction reference" />
                <Textarea v-model="paymentForm.notes" label="Notes" :error="paymentForm.errors.notes" :rows="2" />
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="paying = null">Cancel</Button>
                    <Button type="submit" :loading="paymentForm.processing">Record payment</Button>
                </div>
            </form>
        </Modal>

        <ConfirmDialog
            :show="!!deleting"
            title="Delete customer?"
            :message="`Delete ${deleting?.name}? Customers with transaction history cannot be deleted.`"
            confirm-label="Delete customer"
            :processing="deleteProcessing"
            @close="deleting = null"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
