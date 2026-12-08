<script setup>
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';
import Badge from '@/Components/ui/Badge.vue';
import Modal from '@/Components/ui/Modal.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useDebounce } from '@/lib/format';
import { Pencil, Plus, Search, Scale, Trash2 } from 'lucide-vue-next';

const props = defineProps({
    units: { type: Object, required: true },
    allUnits: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    canManage: { type: Boolean, default: false },
});

const search = ref(props.filters.search || '');
watch(
    search,
    useDebounce(() => {
        router.get(route('units.index'), { search: search.value || undefined }, { preserveState: true, preserveScroll: true, replace: true });
    }, 300),
);

const showModal = ref(false);
const editing = ref(null);
const form = useForm({ name: '', short_name: '', conversion_factor: 1, base_unit_id: '', is_active: true });

const deleting = ref(null);
const deleteProcessing = ref(false);

const baseOptions = (currentId) =>
    props.allUnits
        .filter((unit) => unit.id !== currentId)
        .map((unit) => ({ value: unit.id, label: `${unit.name} (${unit.short_name})` }));

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.conversion_factor = 1;
    form.is_active = true;
    showModal.value = true;
}

function openEdit(unit) {
    editing.value = unit;
    form.clearErrors();
    form.name = unit.name;
    form.short_name = unit.short_name;
    form.conversion_factor = unit.conversion_factor;
    form.base_unit_id = unit.base_unit_id || '';
    form.is_active = unit.is_active;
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
        form.put(route('units.update', editing.value.id), options);
    } else {
        form.post(route('units.store'), options);
    }
}

function confirmDelete() {
    deleteProcessing.value = true;
    router.delete(route('units.destroy', deleting.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleting.value = null;
        },
    });
}
</script>

<template>
    <Head title="Units" />
    <AppLayout>
        <PageHeader title="Units of measure" subtitle="Define how products are sold and how bulk packs convert to base stock.">
            <template #actions>
                <Button v-if="canManage" size="sm" @click="openCreate">
                    <template #icon><Plus class="h-4 w-4" /></template>
                    Add unit
                </Button>
            </template>
        </PageHeader>

        <Card :padded="false">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                <div class="relative w-full max-w-xs">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="search" type="search" class="field pl-9" placeholder="Search units" aria-label="Search units" />
                </div>
                <p class="text-xs text-ink-muted">{{ units.total }} units</p>
            </div>

            <div v-if="units.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Unit</th>
                            <th>Short name</th>
                            <th>Base unit</th>
                            <th class="text-right">Conversion</th>
                            <th class="text-right">Products</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="unit in units.data" :key="unit.id">
                            <td class="font-semibold">{{ unit.name }}</td>
                            <td><span class="rounded bg-surface-muted px-1.5 py-0.5 text-xs font-semibold">{{ unit.short_name }}</span></td>
                            <td class="text-ink-muted">{{ unit.base_unit || '—' }}</td>
                            <td class="text-right">{{ Number(unit.conversion_factor).toLocaleString('en-PK', { maximumFractionDigits: 4 }) }}×</td>
                            <td class="text-right">{{ unit.products_count }}</td>
                            <td><Badge :variant="unit.is_active ? 'success' : 'neutral'" dot>{{ unit.is_active ? 'Active' : 'Inactive' }}</Badge></td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <Button v-if="canManage" variant="ghost" size="xs" @click="openEdit(unit)">
                                        <template #icon><Pencil class="h-3.5 w-3.5" /></template>
                                        Edit
                                    </Button>
                                    <Button v-if="canManage" variant="danger-soft" size="xs" @click="deleting = unit">
                                        <template #icon><Trash2 class="h-3.5 w-3.5" /></template>
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState v-else :icon="Scale" title="No units found" description="Add units such as piece, kilogram, litre or carton." />

            <Pagination :paginator="units" />
        </Card>

        <Modal :show="showModal" :title="editing ? 'Edit unit' : 'New unit'" description="Conversion factor defines how many base units one of this unit contains." @close="closeModal">
            <form class="space-y-4 p-5" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Input v-model="form.name" label="Unit name" :error="form.errors.name" required placeholder="e.g. Kilogram" />
                    <Input v-model="form.short_name" label="Short name" :error="form.errors.short_name" required placeholder="e.g. kg" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Input v-model="form.conversion_factor" type="number" step="0.0001" min="0.0001" label="Conversion factor" :error="form.errors.conversion_factor" hint="Base units per 1 of this unit" required />
                    <Select v-model="form.base_unit_id" label="Base unit" :options="baseOptions(editing?.id)" placeholder="None (base unit)" :error="form.errors.base_unit_id" />
                </div>
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                    Active
                </label>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="closeModal">Cancel</Button>
                    <Button type="submit" :loading="form.processing">{{ editing ? 'Save changes' : 'Create unit' }}</Button>
                </div>
            </form>
        </Modal>

        <ConfirmDialog
            :show="!!deleting"
            title="Delete unit?"
            :message="`Delete ${deleting?.name}? Units used by products cannot be deleted.`"
            confirm-label="Delete unit"
            :processing="deleteProcessing"
            @close="deleting = null"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
