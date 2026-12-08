<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useFormat } from '@/lib/format';
import {
    ArrowLeft,
    Barcode,
    CalendarClock,
    History,
    Image as ImageIcon,
    Package,
    PackageSearch,
    Pencil,
    Printer,
    Tag,
} from 'lucide-vue-next';

const props = defineProps({
    product: { type: Object, required: true },
    movements: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: false },
    canAdjust: { type: Boolean, default: false },
});

const { money, number, date, dateTime } = useFormat();

const margin = computed(() => {
    const price = Number(props.product.selling_price) || 0;
    const cost = Number(props.product.cost_price) || 0;
    if (price <= 0) return null;
    return ((price - cost) / price) * 100;
});

const movementVariants = {
    opening: 'info',
    purchase: 'success',
    purchase_return: 'warning',
    sale: 'brand',
    sale_return: 'warning',
    adjustment: 'info',
    damage: 'danger',
    wastage: 'danger',
};
</script>

<template>
    <Head :title="product.name" />
    <AppLayout>
        <PageHeader :title="product.name" :subtitle="`${product.sku}${product.barcode ? ' · ' + product.barcode : ''}`">
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('products.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    Products
                </Button>
                <Button variant="secondary" size="sm" :href="route('products.barcodes', product.id)" target="_blank">
                    <template #icon><Barcode class="h-4 w-4" /></template>
                    Barcodes
                </Button>
                <Button v-if="canAdjust" variant="secondary" size="sm" :href="route('inventory.adjust', { product: product.id })">
                    <template #icon><PackageSearch class="h-4 w-4" /></template>
                    Adjust stock
                </Button>
                <Button v-if="canEdit" size="sm" :href="route('products.edit', product.id)">
                    <template #icon><Pencil class="h-4 w-4" /></template>
                    Edit product
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-5 xl:grid-cols-3">
            <Card class="xl:col-span-2" title="Product overview">
                <div class="grid gap-5 sm:grid-cols-[180px_1fr]">
                    <div class="flex aspect-square items-center justify-center overflow-hidden rounded-xl border border-line bg-surface-muted">
                        <img v-if="product.image_path" :src="product.image_path" :alt="product.name" class="h-full w-full object-cover" />
                        <ImageIcon v-else class="h-10 w-10 text-ink-soft" />
                    </div>
                    <div class="space-y-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <Badge :variant="product.is_active ? 'success' : 'neutral'" dot>{{ product.is_active ? 'Active' : 'Inactive' }}</Badge>
                            <Badge :variant="product.stock_quantity <= 0 ? 'danger' : product.stock_quantity <= product.min_stock_level ? 'warning' : 'success'">
                                {{ number(product.stock_quantity, 3) }} {{ product.unit }} in stock
                            </Badge>
                            <Badge v-if="product.track_expiry && product.expiry_date" variant="info">
                                <CalendarClock class="h-3 w-3" /> Expires {{ date(product.expiry_date) }}
                            </Badge>
                        </div>

                        <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                            <div>
                                <dt class="text-xs text-ink-muted">Category</dt>
                                <dd class="font-medium text-ink">{{ product.category || 'Uncategorised' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-muted">Unit</dt>
                                <dd class="font-medium text-ink">{{ product.unit }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-muted">Selling price</dt>
                                <dd class="font-display text-lg font-bold text-ink">{{ money(product.selling_price) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-muted">Wholesale price</dt>
                                <dd class="font-medium text-ink">{{ money(product.wholesale_price) }}</dd>
                            </div>
                            <div v-if="product.cost_price !== null">
                                <dt class="text-xs text-ink-muted">Cost price</dt>
                                <dd class="font-medium text-ink">{{ money(product.cost_price) }}</dd>
                            </div>
                            <div v-if="margin !== null">
                                <dt class="text-xs text-ink-muted">Gross margin</dt>
                                <dd class="font-medium text-ink">{{ margin.toFixed(1) }}%</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-muted">Tax rate</dt>
                                <dd class="font-medium text-ink">{{ number(product.tax_rate, 2) }}%</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-muted">Minimum stock</dt>
                                <dd class="font-medium text-ink">{{ number(product.min_stock_level, 3) }}</dd>
                            </div>
                        </dl>

                        <div v-if="product.description" class="rounded-lg bg-surface-muted/60 p-3 text-sm text-ink-muted">
                            {{ product.description }}
                        </div>
                    </div>
                </div>
            </Card>

            <div class="space-y-5">
                <Card title="Quick facts">
                    <div class="space-y-3 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="flex items-center gap-2 text-ink-muted"><Tag class="h-4 w-4" /> SKU</span>
                            <span class="font-semibold text-ink">{{ product.sku }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="flex items-center gap-2 text-ink-muted"><Barcode class="h-4 w-4" /> Barcode</span>
                            <span class="font-semibold text-ink">{{ product.barcode || '—' }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="flex items-center gap-2 text-ink-muted"><Package class="h-4 w-4" /> Stock</span>
                            <span class="font-semibold text-ink">{{ number(product.stock_quantity, 3) }} {{ product.unit }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="flex items-center gap-2 text-ink-muted"><Printer class="h-4 w-4" /> Added</span>
                            <span class="font-semibold text-ink">{{ date(product.created_at) }}</span>
                        </div>
                    </div>
                </Card>

                <Card title="Stock value">
                    <div class="space-y-2 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-ink-muted">Retail value</span>
                            <span class="font-semibold text-ink">{{ money(product.stock_quantity * product.selling_price) }}</span>
                        </div>
                        <div v-if="product.cost_price !== null" class="flex items-center justify-between">
                            <span class="text-ink-muted">Cost value</span>
                            <span class="font-semibold text-ink">{{ money(product.stock_quantity * product.cost_price) }}</span>
                        </div>
                    </div>
                </Card>
            </div>
        </div>

        <Card class="mt-5" title="Recent stock movements" description="Last 25 ledger entries for this product." :padded="false">
            <div v-if="movements.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th class="text-right">Quantity</th>
                            <th class="text-right">Before</th>
                            <th class="text-right">After</th>
                            <th>Reason</th>
                            <th>User</th>
                            <th class="text-right">When</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="movement in movements" :key="movement.id">
                            <td><Badge :variant="movementVariants[movement.type] || 'neutral'">{{ movement.type.replaceAll('_', ' ') }}</Badge></td>
                            <td class="text-right font-semibold" :class="movement.quantity >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                                {{ movement.quantity > 0 ? '+' : '' }}{{ number(movement.quantity, 3) }}
                            </td>
                            <td class="text-right text-ink-muted">{{ number(movement.previous_stock, 3) }}</td>
                            <td class="text-right text-ink-muted">{{ number(movement.new_stock, 3) }}</td>
                            <td class="max-w-xs truncate text-ink-muted">{{ movement.reason || '—' }}</td>
                            <td class="text-ink-muted">{{ movement.user || 'System' }}</td>
                            <td class="text-right text-xs text-ink-muted">{{ dateTime(movement.occurred_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <EmptyState v-else :icon="History" title="No stock movements" description="This product has not moved since it was created." />
        </Card>
    </AppLayout>
</template>
