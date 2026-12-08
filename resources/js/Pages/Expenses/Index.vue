<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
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
import { FolderCog, Pencil, Plus, Receipt, Search, Trash2, Wallet } from 'lucide-vue-next';

const props = defineProps({
    expenses: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    permissions: { type: Object, default: () => ({ manage: false, delete: false }) },
});

const { money, date } = useFormat();

const search = ref(props.filters.search || '');
const filters = reactive({
    category: props.filters.category || '',
    from: props.filters.from || '',
    to: props.filters.to || '',
});

function applyFilters() {
    router.get(
        route('expenses.index'),
        {
            search: search.value || undefined,
            category: filters.category || undefined,
            from: filters.from || undefined,
            to: filters.to || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(search, useDebounce(() => applyFilters(), 300));
watch(() => [filters.category, filters.from, filters.to], () => applyFilters());

const categoryOptions = computed(() =>
    props.categories.filter((category) => category.is_active).map((category) => ({ value: category.id, label: category.name })),
);
const methodOptions = computed(() => props.paymentMethods.map((method) => ({ value: method.id, label: method.name })));

const showModal = ref(false);
const editing = ref(null);
const form = useForm({
    expense_category_id: '',
    amount: '',
    expense_date: new Date().toISOString().slice(0, 10),
    description: '',
    payment_method_id: '',
    reference: '',
});

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.expense_date = new Date().toISOString().slice(0, 10);
    showModal.value = true;
}

function openEdit(expense) {
    editing.value = expense;
    form.clearErrors();
    form.expense_category_id = expense.category_id || '';
    form.amount = expense.amount;
    form.expense_date = expense.expense_date || '';
    form.description = expense.description || '';
    form.payment_method_id = expense.payment_method_id || '';
    form.reference = expense.reference || '';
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
        form.put(route('expenses.update', editing.value.id), options);
    } else {
        form.post(route('expenses.store'), options);
    }
}

const deleting = ref(null);
const deleteProcessing = ref(false);

function confirmDelete() {
    deleteProcessing.value = true;
    router.delete(route('expenses.destroy', deleting.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleting.value = null;
        },
    });
}

const showCategories = ref(false);
const editingCategory = ref(null);
const categoryForm = useForm({ name: '', description: '', is_active: true });

function openCategories() {
    resetCategoryForm();
    showCategories.value = true;
}

function resetCategoryForm() {
    editingCategory.value = null;
    categoryForm.reset();
    categoryForm.clearErrors();
    categoryForm.is_active = true;
}

function editCategory(category) {
    editingCategory.value = category;
    categoryForm.clearErrors();
    categoryForm.name = category.name;
    categoryForm.description = category.description || '';
    categoryForm.is_active = category.is_active;
}

function submitCategory() {
    const options = { preserveScroll: true, onSuccess: () => resetCategoryForm() };
    if (editingCategory.value) {
        categoryForm.put(route('expense-categories.update', editingCategory.value.id), options);
    } else {
        categoryForm.post(route('expense-categories.store'), options);
    }
}
</script>

<template>
    <Head title="Expenses" />
    <AppLayout>
        <PageHeader title="Expenses" subtitle="Record operating costs and keep your profit reports accurate.">
            <template #actions>
                <Button v-if="permissions.manage" variant="secondary" size="sm" @click="openCategories">
                    <template #icon><FolderCog class="h-4 w-4" /></template>
                    Categories
                </Button>
                <Button v-if="permissions.manage" size="sm" @click="openCreate">
                    <template #icon><Plus class="h-4 w-4" /></template>
                    Add expense
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-300">
                        <Wallet class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-sm text-ink-muted">Expenses in period</p>
                        <p class="font-display text-2xl font-bold text-ink">{{ money(summary.total) }}</p>
                    </div>
                </div>
            </div>
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
                        <Receipt class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-sm text-ink-muted">Entries</p>
                        <p class="font-display text-2xl font-bold text-ink">{{ summary.count || 0 }}</p>
                    </div>
                </div>
            </div>
        </div>

        <Card class="mt-5" :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="relative">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="search" type="search" class="field pl-9" placeholder="Search description or reference" aria-label="Search expenses" />
                </div>
                <select v-model="filters.category" class="field" aria-label="Filter expense category">
                    <option value="">All categories</option>
                    <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                </select>
                <input v-model="filters.from" type="date" class="field" aria-label="From date" />
                <input v-model="filters.to" type="date" class="field" aria-label="To date" />
            </div>

            <div v-if="expenses.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Category</th>
                            <th>Description</th>
                            <th>Method</th>
                            <th>Recorded by</th>
                            <th class="text-right">Amount</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="expense in expenses.data" :key="expense.id">
                            <td class="whitespace-nowrap text-xs text-ink-muted">{{ date(expense.expense_date) }}</td>
                            <td class="font-medium text-ink">{{ expense.category || '—' }}</td>
                            <td>
                                <p class="text-ink">{{ expense.description }}</p>
                                <p v-if="expense.reference" class="text-xs text-ink-muted">{{ expense.reference }}</p>
                            </td>
                            <td class="text-ink-muted">{{ expense.method || '—' }}</td>
                            <td class="text-ink-muted">{{ expense.creator || '—' }}</td>
                            <td class="text-right font-semibold">{{ money(expense.amount) }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <Button v-if="permissions.manage" variant="ghost" size="xs" @click="openEdit(expense)">
                                        <template #icon><Pencil class="h-3.5 w-3.5" /></template>
                                    </Button>
                                    <Button v-if="permissions.delete" variant="danger-soft" size="xs" @click="deleting = expense">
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
                :icon="Wallet"
                title="No expenses found"
                :description="search || filters.category ? 'Try a different search or category.' : 'Record your first expense to start tracking operating costs.'"
            >
                <template v-if="permissions.manage && !search && !filters.category" #action>
                    <Button size="sm" @click="openCreate">Add expense</Button>
                </template>
            </EmptyState>

            <Pagination :paginator="expenses" />
        </Card>

        <Modal :show="showModal" :title="editing ? 'Edit expense' : 'New expense'" max-width="lg" @close="closeModal">
            <form class="space-y-4 p-5" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="field-label" for="expense-category">Category <span class="text-rose-500">*</span></label>
                        <select id="expense-category" v-model="form.expense_category_id" class="field" :class="form.errors.expense_category_id ? 'field-error' : ''">
                            <option value="">Select category</option>
                            <option v-for="option in categoryOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                        <p v-if="form.errors.expense_category_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ form.errors.expense_category_id }}</p>
                    </div>
                    <Input v-model="form.amount" type="number" step="0.01" min="0.01" label="Amount" :error="form.errors.amount" required />
                    <Input v-model="form.expense_date" type="date" label="Expense date" :error="form.errors.expense_date" required />
                    <div>
                        <label class="field-label" for="expense-method">Payment method</label>
                        <select id="expense-method" v-model="form.payment_method_id" class="field">
                            <option value="">Not specified</option>
                            <option v-for="option in methodOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                        <p v-if="form.errors.payment_method_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ form.errors.payment_method_id }}</p>
                    </div>
                </div>
                <Textarea v-model="form.description" label="Description" :error="form.errors.description" :rows="2" required placeholder="What was this expense for?" />
                <Input v-model="form.reference" label="Reference" :error="form.errors.reference" placeholder="Bill number or voucher reference" />
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="closeModal">Cancel</Button>
                    <Button type="submit" :loading="form.processing">{{ editing ? 'Save changes' : 'Record expense' }}</Button>
                </div>
            </form>
        </Modal>

        <Modal :show="showCategories" title="Expense categories" description="Create and maintain the categories used to group expenses." max-width="lg" @close="showCategories = false">
            <div class="space-y-4 p-5">
                <form class="space-y-3 rounded-xl border border-line bg-surface-muted/50 p-4" @submit.prevent="submitCategory">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <Input v-model="categoryForm.name" label="Category name" :error="categoryForm.errors.name" required placeholder="e.g. Utilities" />
                        <label class="flex items-end gap-2 pb-2.5 text-sm text-ink">
                            <input v-model="categoryForm.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                            Active
                        </label>
                    </div>
                    <Textarea v-model="categoryForm.description" label="Description" :error="categoryForm.errors.description" :rows="2" placeholder="Optional" />
                    <div class="flex justify-end gap-2">
                        <Button v-if="editingCategory" variant="secondary" size="sm" @click="resetCategoryForm">Cancel edit</Button>
                        <Button type="submit" size="sm" :loading="categoryForm.processing">
                            {{ editingCategory ? 'Save category' : 'Add category' }}
                        </Button>
                    </div>
                </form>

                <div v-if="categories.length" class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Status</th>
                                <th class="text-right"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="category in categories" :key="category.id">
                                <td class="font-medium text-ink">{{ category.name }}</td>
                                <td>
                                    <Badge :variant="category.is_active ? 'success' : 'neutral'" dot>{{ category.is_active ? 'Active' : 'Inactive' }}</Badge>
                                </td>
                                <td class="text-right">
                                    <Button variant="ghost" size="xs" @click="editCategory(category)">
                                        <template #icon><Pencil class="h-3.5 w-3.5" /></template>
                                        Edit
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-sm text-ink-muted">No categories yet. Add your first one above.</p>
            </div>
        </Modal>

        <ConfirmDialog
            :show="!!deleting"
            title="Delete expense?"
            :message="`Delete this ${money(deleting?.amount)} expense? This cannot be undone.`"
            confirm-label="Delete expense"
            :processing="deleteProcessing"
            @close="deleting = null"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
