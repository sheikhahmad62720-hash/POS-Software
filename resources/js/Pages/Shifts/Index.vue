<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import Input from '@/Components/ui/Input.vue';
import Textarea from '@/Components/ui/Textarea.vue';
import Modal from '@/Components/ui/Modal.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useFormat } from '@/lib/format';
import { Banknote, CircleDollarSign, Clock3, Plus, Wallet } from 'lucide-vue-next';

const props = defineProps({
    shift: { type: Object, default: null },
    shifts: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    canOpen: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
});

const { money, dateTime } = useFormat();

const filters = reactive({
    status: props.filters.status || '',
    from: props.filters.from || '',
    to: props.filters.to || '',
    search: '',
});

function applyFilters() {
    router.get(route('shifts.index'), {
        status: filters.status || undefined,
        from: filters.from || undefined,
        to: filters.to || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
}

watch(() => filters.status, applyFilters);

const openModal = ref(false);
const form = useForm({ opening_cash: '', notes: '' });

function openShift() {
    form.reset();
    form.clearErrors();
    openModal.value = true;
}

function submitOpen() {
    form.post(route('shifts.open'), {
        preserveScroll: true,
        onSuccess: () => {
            openModal.value = false;
            form.reset();
        },
    });
}
</script>

<template>
    <Head title="Cash shifts" />
    <AppLayout>
        <PageHeader
            title="Cash shifts"
            :subtitle="canManage ? 'Monitor every cashier register, expected cash and end-of-shift variance.' : 'Open your register, track cash movements and close your shift accurately.'"
        >
            <template #actions>
                <Button v-if="canOpen && !shift" size="sm" @click="openShift">
                    <template #icon><Plus class="h-4 w-4" /></template>
                    Open shift
                </Button>
                <Button v-if="shift" size="sm" :href="route('shifts.show', shift.id)">Manage current shift</Button>
            </template>
        </PageHeader>

        <div v-if="shift" class="mb-5 overflow-hidden rounded-2xl border border-brand-200 bg-gradient-to-br from-brand-600 to-emerald-800 p-5 text-white shadow-lg dark:border-brand-500/20">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-brand-100">
                        <Clock3 class="h-4 w-4" /> Current open shift
                    </p>
                    <p class="mt-2 font-display text-2xl font-bold">Started {{ dateTime(shift.opened_at) }}</p>
                    <p class="mt-1 text-sm text-brand-100">Expected cash is recalculated from the cash movement ledger.</p>
                </div>
                <Button :href="route('shifts.show', shift.id)" variant="secondary" size="sm">Open register details</Button>
            </div>
            <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-xl bg-white/10 p-4 backdrop-blur">
                    <p class="text-xs text-brand-100">Opening cash</p>
                    <p class="mt-1 font-display text-xl font-bold">{{ money(shift.opening_cash) }}</p>
                </div>
                <div class="rounded-xl bg-white/10 p-4 backdrop-blur">
                    <p class="text-xs text-brand-100">Cash sales</p>
                    <p class="mt-1 font-display text-xl font-bold">{{ money(shift.cash_sales) }}</p>
                </div>
                <div class="rounded-xl bg-white/10 p-4 backdrop-blur">
                    <p class="text-xs text-brand-100">Refunds / payouts</p>
                    <p class="mt-1 font-display text-xl font-bold">{{ money(shift.cash_refunds) }} / {{ money(shift.cash_payouts) }}</p>
                </div>
                <div class="rounded-xl bg-white p-4 text-ink">
                    <p class="text-xs text-ink-muted">Expected cash</p>
                    <p class="mt-1 font-display text-xl font-bold text-brand-700">{{ money(shift.expected_cash) }}</p>
                </div>
            </div>
        </div>

        <div v-else class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-200">
            <p class="font-semibold">No open cash shift.</p>
            <p class="mt-0.5">A cashier shift is required before taking cash payments in the POS.</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <StatCard label="Shifts listed" :value="String(shifts.total)" :icon="Clock3" accent="brand" />
            <StatCard label="Current opening float" :value="money(shift?.opening_cash)" :icon="Banknote" accent="sky" />
            <StatCard label="Current expected cash" :value="money(shift?.expected_cash)" :icon="Wallet" accent="amber" />
        </div>

        <Card class="mt-5" :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-3">
                <select v-model="filters.status" class="field" aria-label="Filter shift status">
                    <option value="">All statuses</option>
                    <option value="open">Open</option>
                    <option value="closed">Closed</option>
                </select>
                <input v-model="filters.from" type="date" class="field" aria-label="From date" @change="applyFilters" />
                <input v-model="filters.to" type="date" class="field" aria-label="To date" @change="applyFilters" />
            </div>

            <div v-if="shifts.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Shift</th>
                            <th>Cashier</th>
                            <th>Opened</th>
                            <th>Closed</th>
                            <th class="text-right">Opening</th>
                            <th class="text-right">Cash sales</th>
                            <th class="text-right">Expected</th>
                            <th class="text-right">Actual</th>
                            <th class="text-right">Difference</th>
                            <th>Status</th>
                            <th class="text-right"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in shifts.data" :key="item.id">
                            <td class="font-semibold">#{{ item.id }}</td>
                            <td><Link :href="route('shifts.show', item.id)" class="text-ink hover:text-brand-700">{{ item.cashier || '-' }}</Link></td>
                            <td class="text-xs text-ink-muted">{{ dateTime(item.opened_at) }}</td>
                            <td class="text-xs text-ink-muted">{{ item.closed_at ? dateTime(item.closed_at) : '-' }}</td>
                            <td class="text-right text-ink-muted">{{ money(item.opening_cash) }}</td>
                            <td class="text-right">{{ money(item.cash_sales) }}</td>
                            <td class="text-right font-semibold">{{ money(item.expected_cash) }}</td>
                            <td class="text-right text-ink-muted">{{ item.actual_cash === null ? '-' : money(item.actual_cash) }}</td>
                            <td class="text-right font-semibold" :class="item.difference > 0 ? 'text-emerald-600' : item.difference < 0 ? 'text-rose-600' : 'text-ink-muted'">
                                {{ item.difference === null ? '-' : money(item.difference) }}
                            </td>
                            <td><Badge :variant="item.status === 'open' ? 'success' : 'neutral'" dot>{{ item.status }}</Badge></td>
                            <td class="text-right"><Button variant="ghost" size="xs" :href="route('shifts.show', item.id)">View</Button></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState v-else :icon="Clock3" title="No shifts found" description="Open a cash shift to start recording cash sales." />

            <Pagination :paginator="shifts" />
        </Card>

        <Modal :show="openModal" title="Open cash shift" description="Enter the cash float in the drawer. You can only have one open shift at a time." @close="openModal = false">
            <form class="space-y-4 p-5" @submit.prevent="submitOpen">
                <Input v-model="form.opening_cash" type="number" step="0.01" min="0" label="Opening cash" :error="form.errors.opening_cash" required autofocus>
                    <template #prefix><CircleDollarSign class="h-4 w-4" /></template>
                </Input>
                <Textarea v-model="form.notes" label="Notes" :error="form.errors.notes" :rows="3" placeholder="Optional handover notes" />
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="openModal = false">Cancel</Button>
                    <Button type="submit" :loading="form.processing">Open shift</Button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
