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
    Building2,
    CreditCard,
    HandCoins,
    Mail,
    Pencil,
    Phone,
    Plus,
    Search,
    Trash2,
    Truck,
} from 'lucide-vue-next';

const props = defineProps({
    suppliers: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    paymentMethods: { type: Array, default: () => [] },
    permissions: { type: Object, default: () => ({ manage: false, pay: false }) },
});

const { money } = useFormat();

const search = ref(props.filters.search || '');
const status = ref(props.filters.status || '');

function applyFilters() {
    router.get(
        route('suppliers.index'),
        {
            search: search.value || undefined,
            status: status.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(search, useDebounce(() => applyFilters(), 300));
watch(status, () => applyFilters());

const pagePayable = computed(() =>
    props.suppliers.data.reduce((sum, supplier) => sum + Number(supplier.payable), 0),
);
const withBalance = computed(() => props.suppliers.data.filter((supplier) => Number(supplier.payable) > 0.009).length);

const showModal = ref(false);
const editing = ref(null);
const form = useForm({
    name: '',
    company_name: '',
    phone: '',
    email: '',
    address: '',
    opening_balance: 0,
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

function openEdit(supplier) {
    editing.value = supplier;
    form.clearErrors();
    form.name = supplier.name || '';
    form.company_name = supplier.company_name || '';
    form.phone = supplier.phone || '';
    form.email = supplier.email || '';
    form.address = supplier.address || '';
    form.opening_balance = supplier.opening_balance ?? 0;
    form.notes = supplier.notes || '';
    form.is_active = supplier.is_active;
    showModal.value = true;
}

function closeModal() {
    showModal.value = false;
    editing.value = null;
    form.reset();
    form.clearErrors();
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => closeModal(),
    };

    if (editing.value) {
        form.put(route('suppliers.update', editing.value.id), options);
    } else {
        form.post(route('suppliers.store'), options);
    }
}

function toggle(supplier) {
    router.patch(route('suppliers.toggle', supplier.id), {}, { preserveScroll: true });
}

const deleting = ref(null);
const deleteProcessing = ref(false);

function confirmDelete() {
    deleteProcessing.value = true;
    router.delete(route('suppliers.destroy', deleting.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleting.value = null;
        },
    });
}

const paying = ref(null);
const paymentForm = useForm({
    amount: '',
    payment_method_id: '',
    reference: '',
});

function openPayment(supplier) {
    paying.value = supplier;
    paymentForm.reset();
    paymentForm.clearErrors();
    paymentForm.amount = Number(supplier.payable) > 0 ? Number(supplier.payable).toFixed(2) : '';
}

function submitPayment() {
    paymentForm.post(route('suppliers.payments.store', paying.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            paying.value = null;
            paymentForm.reset();
        },
    });
}

const methodOptions = computed(() =>
    props.paymentMethods.map((method) => ({ value: method.id, label: method.name })),
);
</script>

<template>
    <Head title="Suppliers" />
    <AppLayout>
        <PageHeader
            title="Suppliers"
            subtitle="Manage vendor contacts, purchase history and payable balances."
        >
            <template #actions>
                <Button v-if="permissions.manage" size="sm" @click="openCreate">
                    <template #icon><Plus class="h-4 w-4" /></template>
                    Add supplier
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
                        <Truck class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-sm text-ink-muted">Suppliers</p>
                        <p class="font-display text-xl font-bold text-ink">{{ suppliers.total }}</p>
                    </div>
                </div>
            </div>
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-300">
                        <HandCoins class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-sm text-ink-muted">Payable on this page</p>
                        <p class="font-display text-xl font-bold text-ink">{{ money(pagePayable) }}</p>
                    </div>
                </div>
            </div>
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-sky-50 text-sky-600 dark:bg-sky-500/10 dark:text-sky-300">
                        <CreditCard class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-sm text-ink-muted">With outstanding balance</p>
                        <p class="font-display text-xl font-bold text-ink">{{ withBalance }}</p>
                    </div>
                </div>
            </div>
        </div>

        <Card class="mt-5" :padded="false">
            <div class="flex flex-wrap items-center gap-3 border-b border-line px-4 py-3">
                <div class="relative w-full max-w-xs">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="search" type="search" class="field pl-9" placeholder="Search name, company or phone" aria-label="Search suppliers" />
                </div>
                <select v-model="status" class="field w-auto min-w-[10rem]" aria-label="Filter supplier status">
                    <option value="">All suppliers</option>
                    <option value="inactive">Inactive only</option>
                </select>
                <p class="ml-auto text-xs text-ink-muted">{{ suppliers.total }} suppliers</p>
            </div>

            <div v-if="suppliers.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Supplier</th>
                            <th>Contact</th>
                            <th class="text-right">Opening balance</th>
                            <th class="text-right">Payable</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="supplier in suppliers.data" :key="supplier.id">
                            <td>
                                <Link :href="route('suppliers.show', supplier.id)" class="font-semibold text-ink hover:text-brand-700">
                                    {{ supplier.name }}
                                </Link>
                                <p class="text-xs text-ink-muted">{{ supplier.company_name || 'Individual supplier' }}</p>
                            </td>
                            <td>
                                <p class="flex items-center gap-1.5 text-xs text-ink-muted">
                                    <Phone class="h-3.5 w-3.5" /> {{ supplier.phone || '—' }}
                                </p>
                                <p class="mt-0.5 flex items-center gap-1.5 text-xs text-ink-muted">
                                    <Mail class="h-3.5 w-3.5" /> {{ supplier.email || '—' }}
                                </p>
                            </td>
                            <td class="text-right text-ink-muted">{{ money(supplier.opening_balance) }}</td>
                            <td class="text-right font-semibold" :class="Number(supplier.payable) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-ink'">
                                {{ money(supplier.payable) }}
                            </td>
                            <td>
                                <Badge :variant="supplier.is_active ? 'success' : 'neutral'" dot>
                                    {{ supplier.is_active ? 'Active' : 'Inactive' }}
                                </Badge>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <Button v-if="permissions.pay && Number(supplier.payable) > 0" variant="ghost" size="xs" @click="openPayment(supplier)">
                                        Pay
                                    </Button>
                                    <Button variant="ghost" size="xs" :href="route('suppliers.show', supplier.id)">View</Button>
                                    <Button v-if="permissions.manage" variant="ghost" size="xs" @click="openEdit(supplier)">
                                        <template #icon><Pencil class="h-3.5 w-3.5" /></template>
                                    </Button>
                                    <Button v-if="permissions.manage" variant="ghost" size="xs" @click="toggle(supplier)">
                                        {{ supplier.is_active ? 'Disable' : 'Enable' }}
                                    </Button>
                                    <Button v-if="permissions.manage" variant="danger-soft" size="xs" @click="deleting = supplier">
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
                :icon="Building2"
                title="No suppliers found"
                :description="search || status ? 'Try a different search or filter.' : 'Add suppliers to record purchases and track payables.'"
            >
                <template v-if="permissions.manage && !search && !status" #action>
                    <Button size="sm" @click="openCreate">Add supplier</Button>
                </template>
            </EmptyState>

            <Pagination :paginator="suppliers" />
        </Card>

        <Modal :show="showModal" :title="editing ? 'Edit supplier' : 'New supplier'" max-width="lg" @close="closeModal">
            <form class="space-y-4 p-5" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Input v-model="form.name" label="Supplier name" :error="form.errors.name" required autofocus placeholder="Contact person or business" />
                    <Input v-model="form.company_name" label="Company name" :error="form.errors.company_name" placeholder="Optional" />
                    <Input v-model="form.phone" label="Phone" :error="form.errors.phone" placeholder="03xx xxxxxxx" />
                    <Input v-model="form.email" type="email" label="Email" :error="form.errors.email" placeholder="accounts@example.com" />
                </div>
                <Textarea v-model="form.address" label="Address" :error="form.errors.address" :rows="2" placeholder="Optional" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <Input v-model="form.opening_balance" type="number" step="0.01" label="Opening balance" :error="form.errors.opening_balance" hint="Positive means you owe the supplier." />
                </div>
                <Textarea v-model="form.notes" label="Notes" :error="form.errors.notes" :rows="2" placeholder="Optional internal notes" />
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                    Active supplier
                </label>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="closeModal">Cancel</Button>
                    <Button type="submit" :loading="form.processing">{{ editing ? 'Save changes' : 'Create supplier' }}</Button>
                </div>
            </form>
        </Modal>

        <Modal :show="!!paying" title="Record supplier payment" :description="paying ? `Outstanding payable for ${paying.name}.` : ''" max-width="md" @close="paying = null">
            <form v-if="paying" class="space-y-4 p-5" @submit.prevent="submitPayment">
                <div class="rounded-xl border border-line bg-surface-muted p-3 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-ink-muted">Outstanding payable</span>
                        <span class="font-display text-lg font-bold text-ink">{{ money(paying.payable) }}</span>
                    </div>
                </div>
                <Input v-model="paymentForm.amount" type="number" step="0.01" min="0.01" :max="paying.payable" label="Amount" :error="paymentForm.errors.amount" required autofocus />
                <div>
                    <label class="field-label" for="supplier-method">Payment method</label>
                    <select id="supplier-method" v-model="paymentForm.payment_method_id" class="field">
                        <option value="">Select method</option>
                        <option v-for="method in methodOptions" :key="method.value" :value="method.value">{{ method.label }}</option>
                    </select>
                    <p v-if="paymentForm.errors.payment_method_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ paymentForm.errors.payment_method_id }}</p>
                </div>
                <Input v-model="paymentForm.reference" label="Reference" :error="paymentForm.errors.reference" placeholder="Cheque / transaction reference" />
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="paying = null">Cancel</Button>
                    <Button type="submit" :loading="paymentForm.processing">Record payment</Button>
                </div>
            </form>
        </Modal>

        <ConfirmDialog
            :show="!!deleting"
            title="Delete supplier?"
            :message="`Delete ${deleting?.name}? Suppliers with purchase history cannot be deleted.`"
            confirm-label="Delete supplier"
            :processing="deleteProcessing"
            @close="deleting = null"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
