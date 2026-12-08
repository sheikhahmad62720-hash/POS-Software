<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import Modal from '@/Components/ui/Modal.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useDebounce, useFormat } from '@/lib/format';
import { History, Search, ShieldCheck } from 'lucide-vue-next';

const props = defineProps({
    logs: { type: Object, required: true },
    modules: { type: Array, default: () => [] },
    users: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
});

const { dateTime } = useFormat();

const filters = reactive({
    search: props.filters.search || '',
    module: props.filters.module || '',
    user: props.filters.user || '',
    from: props.filters.from || '',
    to: props.filters.to || '',
});

function applyFilters() {
    router.get(route('audit.index'), {
        search: filters.search || undefined,
        module: filters.module || undefined,
        user: filters.user || undefined,
        from: filters.from || undefined,
        to: filters.to || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
}

watch(filters.search, useDebounce(applyFilters, 300));

function clearFilters() {
    filters.search = '';
    filters.module = '';
    filters.user = '';
    filters.from = '';
    filters.to = '';
    applyFilters();
}

const moduleOptions = props.modules.filter(Boolean).map((module) => ({ value: module, label: labelize(module) }));
const userOptions = props.users.map((user) => ({ value: String(user.id), label: user.name }));

const moduleVariants = {
    auth: 'info',
    products: 'brand',
    categories: 'brand',
    units: 'brand',
    sales: 'success',
    purchases: 'warning',
    inventory: 'violet',
    customers: 'sky',
    suppliers: 'sky',
    expenses: 'danger',
    settings: 'neutral',
    users: 'info',
    shifts: 'warning',
    returns: 'warning',
    payment_methods: 'neutral',
};

function labelize(value) {
    return String(value || '')
        .replaceAll('_', ' ')
        .replaceAll('.', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function actionLabel(action) {
    return labelize(action);
}

const selected = ref(null);

function pretty(value) {
    if (value === null || value === undefined || value === '') return '—';

    if (typeof value === 'string') {
        try {
            value = JSON.parse(value);
        } catch {
            return value;
        }
    }

    try {
        return JSON.stringify(value, null, 2);
    } catch {
        return String(value);
    }
}

function hasValues(value) {
    if (!value) return false;
    if (typeof value === 'object') return Object.keys(value).length > 0;
    return true;
}
</script>

<template>
    <Head title="Audit logs" />
    <AppLayout>
        <PageHeader title="Audit logs" subtitle="A tamper-evident trail of sensitive actions across the business.">
            <template #actions>
                <Badge variant="brand">
                    <History class="h-3.5 w-3.5" /> {{ logs.total }} entries
                </Badge>
            </template>
        </PageHeader>

        <Card :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-2 xl:grid-cols-5">
                <div class="relative xl:col-span-2">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="filters.search" type="search" class="field pl-9" placeholder="Search action or module" aria-label="Search audit logs" />
                </div>
                <select v-model="filters.module" class="field" aria-label="Filter module" @change="applyFilters">
                    <option value="">All modules</option>
                    <option v-for="option in moduleOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
                <select v-model="filters.user" class="field" aria-label="Filter user" @change="applyFilters">
                    <option value="">All users</option>
                    <option v-for="option in userOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
                <div class="grid grid-cols-2 gap-2">
                    <input v-model="filters.from" type="date" class="field" aria-label="From date" @change="applyFilters" />
                    <input v-model="filters.to" type="date" class="field" aria-label="To date" @change="applyFilters" />
                </div>
            </div>

            <div v-if="logs.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>User</th>
                            <th>Action</th>
                            <th>Module</th>
                            <th>Record</th>
                            <th>IP address</th>
                            <th class="text-right">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="log in logs.data" :key="log.id">
                            <td class="whitespace-nowrap text-xs text-ink-muted">{{ dateTime(log.created_at) }}</td>
                            <td class="font-semibold text-ink">{{ log.user }}</td>
                            <td>
                                <span class="inline-flex items-center gap-2">
                                    <ShieldCheck class="h-3.5 w-3.5 text-ink-soft" />
                                    {{ actionLabel(log.action) }}
                                </span>
                            </td>
                            <td><Badge :variant="moduleVariants[log.module] || 'neutral'">{{ labelize(log.module) }}</Badge></td>
                            <td class="text-xs text-ink-muted">
                                <template v-if="log.auditable_type">
                                    {{ log.auditable_type }} <span class="text-ink-soft">#{{ log.auditable_id }}</span>
                                </template>
                                <span v-else>—</span>
                            </td>
                            <td class="font-mono text-xs text-ink-muted">{{ log.ip_address || '—' }}</td>
                            <td class="text-right">
                                <Button variant="ghost" size="xs" @click="selected = log">View</Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-else
                :icon="History"
                title="No audit entries found"
                description="Sensitive actions such as sales, stock changes and settings updates will be recorded here."
            />

            <template v-if="logs.data.length">
                <div class="flex items-center justify-between border-t border-line px-4 py-2">
                    <p class="text-xs text-ink-muted">Showing activity matching your filters.</p>
                    <Button variant="ghost" size="xs" @click="clearFilters">Clear filters</Button>
                </div>
                <Pagination :paginator="logs" />
            </template>
        </Card>

        <Modal :show="!!selected" max-width="xl" title="Audit entry" @close="selected = null">
            <div v-if="selected" class="space-y-5 p-5">
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-muted">Action</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ actionLabel(selected.action) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-muted">Module</dt>
                        <dd class="mt-1"><Badge :variant="moduleVariants[selected.module] || 'neutral'">{{ labelize(selected.module) }}</Badge></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-muted">User</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ selected.user }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-muted">Timestamp</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ dateTime(selected.created_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-muted">Record</dt>
                        <dd class="mt-1 text-sm text-ink">{{ selected.auditable_type || '—' }}{{ selected.auditable_id ? ` #${selected.auditable_id}` : '' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-ink-muted">IP address</dt>
                        <dd class="mt-1 font-mono text-sm text-ink">{{ selected.ip_address || '—' }}</dd>
                    </div>
                </dl>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-muted">Before</p>
                        <pre class="max-h-64 overflow-auto rounded-xl border border-line bg-surface-muted p-3 text-xs leading-relaxed text-ink">{{ hasValues(selected.old_values) ? pretty(selected.old_values) : 'No previous values' }}</pre>
                    </div>
                    <div>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-muted">After</p>
                        <pre class="max-h-64 overflow-auto rounded-xl border border-line bg-surface-muted p-3 text-xs leading-relaxed text-ink">{{ hasValues(selected.new_values) ? pretty(selected.new_values) : 'No new values' }}</pre>
                    </div>
                </div>
            </div>
            <div class="flex justify-end border-t border-line bg-surface-muted/50 px-5 py-3.5">
                <Button variant="secondary" @click="selected = null">Close</Button>
            </div>
        </Modal>
    </AppLayout>
</template>
