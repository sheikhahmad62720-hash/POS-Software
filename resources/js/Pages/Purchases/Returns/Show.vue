<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useFormat } from '@/lib/format';
import { ArrowLeft, PackageCheck, RotateCcw, Truck } from 'lucide-vue-next';

const props = defineProps({
    return: { type: Object, required: true },
});

const record = computed(() => props.return);

const { money, number, dateTime } = useFormat();

const statusVariant = (status) => ({ completed: 'success', cancelled: 'danger' }[status] || 'neutral');
</script>

<template>
    <Head  :title="record.return_no" />
    <AppLayout>
        <PageHeader
             :title="record.return_no"
            subtitle="Purchase return to supplier"
            :breadcrumbs="[{ label: 'Purchase returns', href: route('purchase-returns.index') }, { label: record.return_no }]"
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('purchase-returns.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    All returns
                </Button>
                <Button v-if="record.purchase_id" variant="secondary" size="sm" :href="route('purchases.show', record.purchase_id)">
                    <template #icon><Truck class="h-4 w-4" /></template>
                    View purchase
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Return value</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(record.total_amount) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Items returned</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ record.items.length }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Status</p>
                <p class="mt-2"><Badge :variant="statusVariant(record.status)" dot>{{ record.status }}</Badge></p>
                <p class="mt-1 text-xs text-ink-muted">{{ dateTime(record.returned_at) }}</p>
            </div>
        </div>

        <div class="mt-5 grid gap-5 xl:grid-cols-3">
            <Card class="xl:col-span-2" :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <PackageCheck class="h-4 w-4 text-ink-muted" /> Returned items
                        </h2>
                    </div>
                </template>

                <div v-if="record.items.length" class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th class="text-right">Quantity</th>
                                <th class="text-right">Unit cost</th>
                                <th class="text-right">Line total</th>
                                <th>Restock</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in record.items" :key="item.id">
                                <td class="font-semibold text-ink">{{ item.product }}</td>
                                <td class="text-right">{{ number(item.quantity, 3) }}</td>
                                <td class="text-right">{{ money(item.unit_cost) }}</td>
                                <td class="text-right font-semibold">{{ money(item.line_total) }}</td>
                                <td>
                                    <Badge :variant="item.restock ? 'success' : 'neutral'">{{ item.restock ? 'Restocked' : 'Not restocked' }}</Badge>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState v-else :icon="RotateCcw" title="No items" description="This return has no recorded items." />
            </Card>

            <div class="space-y-5">
                <Card title="Details">
                    <dl class="space-y-3 text-sm">
                        <div>
                            <dt class="text-xs text-ink-muted">Supplier</dt>
                            <dd class="font-semibold text-ink">{{ record.supplier || '—' }}</dd>
                            <dd v-if="record.supplier_phone" class="text-xs text-ink-muted">{{ record.supplier_phone }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-ink-muted">Purchase invoice</dt>
                            <dd class="font-semibold text-ink">
                                <Link v-if="record.purchase_id" :href="route('purchases.show', record.purchase_id)" class="hover:text-brand-700">{{ record.purchase_invoice }}</Link>
                                <span v-else>{{ record.purchase_invoice || '—' }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-ink-muted">Created by</dt>
                            <dd class="font-semibold text-ink">{{ record.creator || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-ink-muted">Returned at</dt>
                            <dd class="font-semibold text-ink">{{ dateTime(record.returned_at) }}</dd>
                        </div>
                    </dl>
                </Card>

                <Card v-if="record.reason" title="Reason">
                    <p class="whitespace-pre-line text-sm leading-relaxed text-ink-muted">{{ record.reason }}</p>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
