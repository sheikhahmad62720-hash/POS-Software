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
import { ArrowLeft, FileText, PackageCheck, Printer, Receipt, RotateCcw, UserRound } from 'lucide-vue-next';

const props = defineProps({
    return: { type: Object, required: true },
});

const record = computed(() => props.return);

const { money, number, dateTime } = useFormat();

function openThermal() {
    window.open(route('returns.receipt', { saleReturn: record.value.id, format: 'thermal' }), '_blank');
}

function openA4() {
    window.open(route('returns.receipt', { saleReturn: record.value.id, format: 'a4' }), '_blank');
}
</script>

<template>
    <Head :title="record.return_no" />
    <AppLayout>
        <PageHeader
            :title="record.return_no"
            :subtitle="`Sales return against ${record.invoice_no || 'invoice'} · ${record.customer}`"
            :breadcrumbs="[{ label: 'Sales returns', href: route('returns.index') }, { label: record.return_no }]"
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('returns.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    All returns
                </Button>
                <Button variant="secondary" size="sm" @click="openThermal">
                    <template #icon><Printer class="h-4 w-4" /></template>
                    Thermal
                </Button>
                <Button variant="secondary" size="sm" @click="openA4">
                    <template #icon><FileText class="h-4 w-4" /></template>
                    A4 receipt
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Refund to customer</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(record.refund_amount) }}</p>
                <p class="mt-1 text-xs text-ink-muted">{{ record.refund_method || 'No cash refund' }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Return value</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ money(record.subtotal + record.tax_amount) }}</p>
                <p class="mt-1 text-xs text-ink-muted">Net {{ money(record.subtotal) }} · Tax {{ money(record.tax_amount) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Items returned</p>
                <p class="mt-2 font-display text-2xl font-bold text-ink">{{ record.items.length }}</p>
                <p class="mt-1 text-xs text-ink-muted">{{ dateTime(record.returned_at) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">Status</p>
                <p class="mt-2"><Badge :variant="record.status === 'completed' ? 'success' : 'danger'" dot>{{ record.status }}</Badge></p>
                <p class="mt-1 text-xs text-ink-muted">Processed by {{ record.cashier || '—' }}</p>
            </div>
        </div>

        <div class="mt-5 grid gap-5 xl:grid-cols-3">
            <Card class="xl:col-span-2" :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <PackageCheck class="h-4 w-4 text-ink-muted" /> Returned items
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">Damaged quantities are recorded but not added back to sellable stock.</p>
                    </div>
                </template>

                <div v-if="record.items.length" class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th class="text-right">Quantity</th>
                                <th class="text-right">Restocked</th>
                                <th class="text-right">Damaged</th>
                                <th class="text-right">Unit price</th>
                                <th class="text-right">Net</th>
                                <th class="text-right">Tax</th>
                                <th class="text-right">Line total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in record.items" :key="item.id">
                                <td class="font-semibold text-ink">{{ item.product }}</td>
                                <td class="text-right">{{ number(item.quantity, 3) }}</td>
                                <td class="text-right text-emerald-600 dark:text-emerald-400">{{ number(item.restock_quantity, 3) }}</td>
                                <td class="text-right" :class="item.damaged_quantity > 0 ? 'font-semibold text-rose-600 dark:text-rose-400' : 'text-ink-muted'">{{ number(item.damaged_quantity, 3) }}</td>
                                <td class="text-right">{{ money(item.unit_price) }}</td>
                                <td class="text-right text-ink-muted">{{ money(item.net_amount) }}</td>
                                <td class="text-right text-ink-muted">{{ money(item.tax_amount) }}</td>
                                <td class="text-right font-semibold">{{ money(item.line_total) }}</td>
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
                            <dt class="text-xs text-ink-muted">Invoice</dt>
                            <dd class="font-semibold text-ink">
                                <Link v-if="record.sale_id" :href="route('sales.show', record.sale_id)" class="hover:text-brand-700 dark:hover:text-brand-400">{{ record.invoice_no }}</Link>
                                <span v-else>{{ record.invoice_no || '—' }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-ink-muted">Customer</dt>
                            <dd class="flex items-center gap-1.5 font-semibold text-ink"><UserRound class="h-3.5 w-3.5 text-ink-soft" /> {{ record.customer }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-ink-muted">Processed by</dt>
                            <dd class="font-semibold text-ink">{{ record.cashier || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-ink-muted">Refund method</dt>
                            <dd class="font-semibold text-ink">{{ record.refund_method || 'Applied to outstanding due' }}</dd>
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

                <div class="rounded-xl border border-line bg-surface-muted/60 p-4 text-sm">
                    <p class="flex items-center gap-2 font-semibold text-ink"><Receipt class="h-4 w-4 text-ink-muted" /> Refund summary</p>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div class="flex justify-between">
                            <dt class="text-ink-muted">Return value</dt>
                            <dd class="font-semibold text-ink">{{ money(record.subtotal + record.tax_amount) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-ink-muted">Cash / method refund</dt>
                            <dd class="font-semibold text-ink">{{ money(record.refund_amount) }}</dd>
                        </div>
                        <div class="flex justify-between border-t border-line pt-2">
                            <dt class="text-ink-muted">Applied to due</dt>
                            <dd class="font-semibold text-brand-700 dark:text-brand-400">{{ money(Math.max(0, record.subtotal + record.tax_amount - record.refund_amount)) }}</dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
