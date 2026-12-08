<script setup>
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import Badge from '@/Components/ui/Badge.vue';
import Modal from '@/Components/ui/Modal.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useDebounce, useFormat } from '@/lib/format';
import { Boxes, Pencil, Plus, Search, Trash2 } from 'lucide-vue-next';

const props = defineProps({
    categories: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    canCreate: { type: Boolean, default: false },
    canEdit: { type: Boolean, default: false },
    canDelete: { type: Boolean, default: false },
});

const { date } = useFormat();

const search = ref(props.filters.search || '');
watch(
    search,
    useDebounce(() => {
        router.get(route('categories.index'), { search: search.value || undefined }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 300),
);

const showModal = ref(false);
const editing = ref(null);
const form = useForm({ name: '', description: '', is_active: true });

const deleting = ref(null);
const deleteProcessing = ref(false);

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.is_active = true;
    showModal.value = true;
}

function openEdit(category) {
    editing.value = category;
    form.clearErrors();
    form.name = category.name;
    form.description = category.description || '';
    form.is_active = category.is_active;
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
        form.put(route('categories.update', editing.value.id), options);
    } else {
        form.post(route('categories.store'), options);
    }
}

function toggle(category) {
    router.patch(route('categories.toggle', category.id), {}, { preserveScroll: true });
}

function confirmDelete() {
    deleteProcessing.value = true;
    router.delete(route('categories.destroy', deleting.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleting.value = null;
        },
    });
}
</script>

<template>
    <Head title="Categories" />
    <AppLayout>
        <PageHeader title="Categories" subtitle="Group your products for faster browsing, reporting and POS filtering.">
            <template #actions>
                <Button v-if="canCreate" size="sm" @click="openCreate">
                    <template #icon><Plus class="h-4 w-4" /></template>
                    Add category
                </Button>
            </template>
        </PageHeader>

        <Card :padded="false">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                <div class="relative w-full max-w-xs">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="search" type="search" class="field pl-9" placeholder="Search categories" aria-label="Search categories" />
                </div>
                <p class="text-xs text-ink-muted">{{ categories.total }} categories</p>
            </div>

            <div v-if="categories.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Description</th>
                            <th>Products</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="category in categories.data" :key="category.id">
                            <td>
                                <p class="font-semibold">{{ category.name }}</p>
                                <p class="text-xs text-ink-muted">{{ category.slug }}</p>
                            </td>
                            <td class="max-w-xs truncate text-ink-muted">{{ category.description || '—' }}</td>
                            <td>{{ category.products_count }}</td>
                            <td>
                                <Badge :variant="category.is_active ? 'success' : 'neutral'" dot>{{ category.is_active ? 'Active' : 'Inactive' }}</Badge>
                            </td>
                            <td class="text-xs text-ink-muted">{{ date(category.created_at) }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <Button v-if="canEdit" variant="ghost" size="xs" @click="openEdit(category)">
                                        <template #icon><Pencil class="h-3.5 w-3.5" /></template>
                                        Edit
                                    </Button>
                                    <Button v-if="canEdit" variant="ghost" size="xs" @click="toggle(category)">
                                        {{ category.is_active ? 'Deactivate' : 'Activate' }}
                                    </Button>
                                    <Button v-if="canDelete" variant="danger-soft" size="xs" @click="deleting = category">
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
                :icon="Boxes"
                title="No categories found"
                :description="filters.search ? 'Try a different search term.' : 'Create your first category to organise the catalogue.'"
            >
                <template v-if="canCreate && !filters.search" #action>
                    <Button size="sm" @click="openCreate">Add category</Button>
                </template>
            </EmptyState>

            <Pagination :paginator="categories" />
        </Card>

        <Modal :show="showModal" :title="editing ? 'Edit category' : 'New category'" description="Categories are used across the POS and reports." max-width="md" @close="closeModal">
            <form class="space-y-4 p-5" @submit.prevent="submit">
                <Input v-model="form.name" label="Name" :error="form.errors.name" required autofocus placeholder="e.g. Beverages" />
                <Textarea v-model="form.description" label="Description" :error="form.errors.description" :rows="3" placeholder="Optional internal notes" />
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                    Active and available in the POS
                </label>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="closeModal">Cancel</Button>
                    <Button type="submit" :loading="form.processing">{{ editing ? 'Save changes' : 'Create category' }}</Button>
                </div>
            </form>
        </Modal>

        <ConfirmDialog
            :show="!!deleting"
            title="Delete category?"
            :message="`Delete ${deleting?.name}? Categories with products cannot be deleted.`"
            confirm-label="Delete category"
            :processing="deleteProcessing"
            @close="deleting = null"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
