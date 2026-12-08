<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import Modal from '@/Components/ui/Modal.vue';
import { useDebounce, useFormat } from '@/lib/format';
import {
    AlertTriangle,
    Barcode,
    Download,
    Image as ImageIcon,
    Package,
    PackageSearch,
    Pencil,
    Plus,
    Search,
    Trash2,
    Upload,
} from 'lucide-vue-next';

const props = defineProps({
    products: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    stats: { type: Object, default: () => ({}) },
    permissions: { type: Object, default: () => ({}) },
});

const { money, number } = useFormat();

const filters = reactive({
    search: props.filters.search || '',
    category: props.filters.category || '',
    status: props.filters.status || '',
    sort: props.filters.sort || 'name',
});

function applyFilters() {
    router.get(route('products.index'), {
        search: filters.search || undefined,
        category: filters.category || undefined,
        status: filters.status || undefined,
        sort: filters.sort || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
}

watch(filters.search, useDebounce(applyFilters, 300));

const importOpen = ref(false);
const importForm = useForm({ file: null });

function submitImport() {
    importForm.post(route('products.import'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            importOpen.value = false;
            importForm.reset();
        },
    });
}

const deleting = ref(null);
const deleteProcessing = ref(false);

function toggle(product) {
    router.patch(route('products.toggle', product.id), {}, { preserveScroll: true });
}

function confirmDelete() {
    deleteProcessing.value = true;
    router.delete(route('products.destroy', deleting.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleting.value = null;
        },
    });
}

function stockVariant(product) {
    if (product.stock_quantity <= 0) return 'danger';
    if (product.stock_quantity <= product.min_stock_level) return 'warning';
    return 'success';
}
</script>

<template>
    <Head title="Products" />
    <AppLayout>
        <PageHeader title="Products" subtitle="Your full catalogue with live stock, pricing and barcode control.">
            <template #actions>
                <Button v-if="permissions.import" variant="secondary" size="sm" :href="route('products.export')">
                    <template #icon><Download class="h-4 w-4" /></template>
                    Export CSV
                </Button>
                <Button v-if="permissions.import" variant="secondary" size="sm" @click="importOpen = true">
                    <template #icon><Upload class="h-4 w-4" /></template>
                    Import
                </Button>
                <Button v-if="permissions.create" size="sm" :href="route('products.create')">
                    <template #icon><Plus class="h-4 w-4" /></template>
                    Add product
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Total products" :value="number(stats.total, 0)" :icon="Package" accent="brand" />
            <StatCard label="Active products" :value="number(stats.active, 0)" :icon="PackageSearch" accent="sky" />
            <StatCard label="Low stock" :value="number(stats.low_stock, 0)" :icon="AlertTriangle" accent="amber" hint="At or below minimum level" />
            <StatCard label="Out of stock" :value="number(stats.out_of_stock, 0)" :icon="Package" accent="rose" />
        </div>

        <Card class="mt-5" :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="relative">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="filters.search" type="search" class="field pl-9" placeholder="Search name, SKU or barcode" aria-label="Search products" />
                </div>
                <select v-model="filters.category" class="field" aria-label="Filter by category" @change="applyFilters">
                    <option value="">All categories</option>
                    <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                </select>
                <select v-model="filters.status" class="field" aria-label="Filter by status" @change="applyFilters">
                    <option value="">All statuses</option>
                    <option value="low">Low stock</option>
                    <option value="out">Out of stock</option>
                    <option value="inactive">Inactive</option>
                </select>
                <select v-model="filters.sort" class="field" aria-label="Sort products" @change="applyFilters">
                    <option value="name">Name (A–Z)</option>
                    <option value="newest">Newest first</option>
                    <option value="price_low">Price: low to high</option>
                    <option value="price_high">Price: high to low</option>
                    <option value="stock_low">Stock: low to high</option>
                    <option value="stock_high">Stock: high to low</option>
                </select>
            </div>

            <div v-if="products.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th class="text-right">Price</th>
                            <th v-if="permissions.cost" class="text-right">Cost</th>
                            <th class="text-right">Stock</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="product in products.data" :key="product.id">
                            <td>
                                <div class="flex items-center gap-3">
                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-line bg-surface-muted">
                                        <img v-if="product.image_path" :src="product.image_path" :alt="product.name" class="h-full w-full object-cover" />
                                        <ImageIcon v-else class="h-4 w-4 text-ink-soft" />
                                    </div>
                                    <div class="min-w-0">
                                        <button type="button" class="block max-w-[240px] truncate text-left font-semibold text-ink hover:text-brand-700" @click="router.visit(route('products.show', product.id))">
                                            {{ product.name }}
                                        </button>
                                        <p class="text-xs text-ink-muted">{{ product.sku }}<span v-if="product.barcode"> · {{ product.barcode }}</span></p>
                                    </div>
                                </div>
                            </td>
                            <td class="text-ink-muted">{{ product.category || 'Uncategorised' }}</td>
                            <td class="text-right font-semibold">{{ money(product.selling_price) }}</td>
                            <td v-if="permissions.cost" class="text-right text-ink-muted">{{ product.cost_price === null ? '—' : money(product.cost_price) }}</td>
                            <td class="text-right">
                                <Badge :variant="stockVariant(product)">
                                    {{ number(product.stock_quantity, 3) }} {{ product.unit }}
                                </Badge>
                                <p class="mt-1 text-[11px] text-ink-muted">min {{ number(product.min_stock_level, 3) }}</p>
                            </td>
                            <td>
                                <Badge :variant="product.is_active ? 'success' : 'neutral'" dot>{{ product.is_active ? 'Active' : 'Inactive' }}</Badge>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <Button variant="ghost" size="xs" :href="route('products.show', product.id)">View</Button>
                                    <Button v-if="permissions.edit" variant="ghost" size="xs" :href="route('products.edit', product.id)">
                                        <template #icon><Pencil class="h-3.5 w-3.5" /></template>
                                    </Button>
                                    <Button variant="ghost" size="xs" :href="route('products.barcodes', product.id)" title="Print barcodes" target="_blank">
                                        <template #icon><Barcode class="h-3.5 w-3.5" /></template>
                                    </Button>
                                    <Button v-if="permissions.edit" variant="ghost" size="xs" @click="toggle(product)">
                                        {{ product.is_active ? 'Disable' : 'Enable' }}
                                    </Button>
                                    <Button v-if="permissions.delete" variant="danger-soft" size="xs" @click="deleting = product">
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
                :icon="Package"
                title="No products found"
                :description="filters.search || filters.category || filters.status ? 'Try adjusting your filters.' : 'Add your first product to start selling.'"
            >
                <template v-if="permissions.create && !filters.search && !filters.category && !filters.status" #action>
                    <Button size="sm" :href="route('products.create')">Add product</Button>
                </template>
            </EmptyState>

            <Pagination :paginator="products" />
        </Card>

        <Modal :show="importOpen" title="Import products" description="Upload a CSV exported from Shop 365 or one with matching columns." @close="importOpen = false">
            <form class="space-y-4 p-5" @submit.prevent="submitImport">
                <div class="rounded-lg border border-dashed border-line bg-surface-muted/50 p-5 text-center">
                    <Upload class="mx-auto h-6 w-6 text-ink-soft" />
                    <p class="mt-2 text-sm font-medium text-ink">Choose a CSV file</p>
                    <p class="text-xs text-ink-muted">Required columns: name and selling_price. Existing SKUs are updated.</p>
                    <input type="file" accept=".csv,text/csv" class="field mt-3" @input="importForm.file = $event.target.files[0]" />
                    <p v-if="importForm.errors.file" class="mt-1 text-xs text-rose-600">{{ importForm.errors.file }}</p>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="importOpen = false">Cancel</Button>
                    <Button type="submit" :loading="importForm.processing" :disabled="!importForm.file">Import products</Button>
                </div>
            </form>
        </Modal>

        <ConfirmDialog
            :show="!!deleting"
            title="Delete product?"
            :message="`Delete ${deleting?.name}? Products with remaining stock cannot be deleted.`"
            confirm-label="Delete product"
            :processing="deleteProcessing"
            @close="deleting = null"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
