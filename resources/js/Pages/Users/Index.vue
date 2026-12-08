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
import Modal from '@/Components/ui/Modal.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { useDebounce, useFormat } from '@/lib/format';
import { KeyRound, Pencil, Plus, Search, ShieldCheck, UserCog, Users } from 'lucide-vue-next';

const props = defineProps({
    users: { type: Object, required: true },
    roles: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    canManage: { type: Boolean, default: false },
});

const { dateTime, initials } = useFormat();

const search = ref(props.filters.search || '');
const filters = ref({ role: props.filters.role || '', status: props.filters.status || '' });

function applyFilters() {
    router.get(
        route('users.index'),
        {
            search: search.value || undefined,
            role: filters.value.role || undefined,
            status: filters.value.status || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(search, useDebounce(() => applyFilters(), 300));
watch(filters, () => applyFilters(), { deep: true });

const roleOptions = computed(() => props.roles.map((role) => ({ value: role.id, label: role.name })));
const roleVariant = (role) => (role === 'Super Admin' ? 'danger' : role === 'Manager' ? 'info' : 'brand');

const showCreate = ref(false);
const form = useForm({
    name: '',
    email: '',
    phone: '',
    role_id: '',
    password: '',
    password_confirmation: '',
    is_active: true,
});

function openCreate() {
    form.reset();
    form.clearErrors();
    form.is_active = true;
    showCreate.value = true;
}

function submitCreate() {
    form.post(route('users.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showCreate.value = false;
            form.reset();
        },
    });
}

function toggle(user) {
    router.patch(route('users.toggle', user.id), {}, { preserveScroll: true });
}

const resetting = ref(null);
const passwordForm = useForm({ password: '', password_confirmation: '' });

function openReset(user) {
    resetting.value = user;
    passwordForm.reset();
    passwordForm.clearErrors();
}

function submitReset() {
    passwordForm.put(route('users.password', resetting.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            resetting.value = null;
            passwordForm.reset();
        },
    });
}
</script>

<template>
    <Head title="Users" />
    <AppLayout>
        <PageHeader title="Users" subtitle="Manage staff accounts, roles and access.">
            <template #actions>
                <Button v-if="canManage" size="sm" @click="openCreate">
                    <template #icon><Plus class="h-4 w-4" /></template>
                    Add user
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
                        <Users class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-sm text-ink-muted">Total users</p>
                        <p class="font-display text-xl font-bold text-ink">{{ users.total }}</p>
                    </div>
                </div>
            </div>
            <div v-for="role in roles" :key="role.id" class="card p-5">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-surface-muted text-ink-muted">
                        <ShieldCheck class="h-5 w-5" />
                    </div>
                    <div>
                        <p class="text-sm text-ink-muted">{{ role.name }}</p>
                        <p class="font-display text-xl font-bold text-ink">{{ users.data.filter((user) => user.role === role.name).length }}</p>
                    </div>
                </div>
            </div>
        </div>

        <Card class="mt-5" :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-3">
                <div class="relative">
                    <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
                    <input v-model="search" type="search" class="field pl-9" placeholder="Search name, email or phone" aria-label="Search users" />
                </div>
                <select v-model="filters.role" class="field" aria-label="Filter role">
                    <option value="">All roles</option>
                    <option v-for="role in roles" :key="role.id" :value="role.id">{{ role.name }}</option>
                </select>
                <select v-model="filters.status" class="field" aria-label="Filter status">
                    <option value="">All statuses</option>
                    <option value="inactive">Inactive only</option>
                </select>
            </div>

            <div v-if="users.data.length" class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Role</th>
                            <th>Phone</th>
                            <th>Last login</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="user in users.data" :key="user.id">
                            <td>
                                <div class="flex items-center gap-3">
                                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">{{ initials(user.name) }}</span>
                                    <div>
                                        <p class="font-semibold text-ink">{{ user.name }}</p>
                                        <p class="text-xs text-ink-muted">{{ user.email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td><Badge :variant="roleVariant(user.role)">{{ user.role || 'Unassigned' }}</Badge></td>
                            <td class="text-ink-muted">{{ user.phone || '—' }}</td>
                            <td class="text-xs text-ink-muted">{{ user.last_login_at ? dateTime(user.last_login_at) : 'Never' }}</td>
                            <td><Badge :variant="user.is_active ? 'success' : 'neutral'" dot>{{ user.is_active ? 'Active' : 'Inactive' }}</Badge></td>
                            <td>
                                <div v-if="canManage" class="flex items-center justify-end gap-1">
                                    <Button variant="ghost" size="xs" :href="route('users.edit', user.id)">
                                        <template #icon><Pencil class="h-3.5 w-3.5" /></template>
                                        Edit
                                    </Button>
                                    <Button variant="ghost" size="xs" @click="openReset(user)">
                                        <template #icon><KeyRound class="h-3.5 w-3.5" /></template>
                                        Password
                                    </Button>
                                    <Button variant="ghost" size="xs" @click="toggle(user)">
                                        {{ user.is_active ? 'Disable' : 'Enable' }}
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState v-else :icon="UserCog" title="No users found" description="Try a different search or add a new staff account." />

            <Pagination :paginator="users" />
        </Card>

        <Modal :show="showCreate" title="New user" description="Create a staff account and assign a role." max-width="lg" @close="showCreate = false">
            <form class="space-y-4 p-5" @submit.prevent="submitCreate">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Input v-model="form.name" label="Full name" :error="form.errors.name" required autofocus />
                    <Input v-model="form.email" type="email" label="Email" :error="form.errors.email" required />
                    <Input v-model="form.phone" label="Phone" :error="form.errors.phone" />
                    <div>
                        <label class="field-label" for="user-role">Role <span class="text-rose-500">*</span></label>
                        <select id="user-role" v-model="form.role_id" class="field" :class="form.errors.role_id ? 'field-error' : ''">
                            <option value="">Select role</option>
                            <option v-for="role in roles" :key="role.id" :value="role.id">{{ role.name }}</option>
                        </select>
                        <p v-if="form.errors.role_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ form.errors.role_id }}</p>
                    </div>
                    <Input v-model="form.password" type="password" label="Password" :error="form.errors.password" required hint="At least 8 characters" />
                    <Input v-model="form.password_confirmation" type="password" label="Confirm password" required />
                </div>
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                    Active account
                </label>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="showCreate = false">Cancel</Button>
                    <Button type="submit" :loading="form.processing">Create user</Button>
                </div>
            </form>
        </Modal>

        <Modal :show="!!resetting" title="Reset password" :description="resetting ? `Set a new password for ${resetting.name}.` : ''" max-width="md" @close="resetting = null">
            <form v-if="resetting" class="space-y-4 p-5" @submit.prevent="submitReset">
                <Input v-model="passwordForm.password" type="password" label="New password" :error="passwordForm.errors.password" required autofocus hint="At least 8 characters" />
                <Input v-model="passwordForm.password_confirmation" type="password" label="Confirm new password" required />
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <Button variant="secondary" @click="resetting = null">Cancel</Button>
                    <Button type="submit" :loading="passwordForm.processing">Reset password</Button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
