<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Badge from '@/Components/ui/Badge.vue';
import Input from '@/Components/ui/Input.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import { Info, Lock, Search, ShieldCheck, Users } from 'lucide-vue-next';

const props = defineProps({
    permissions: { type: Array, default: () => [] },
    roles: { type: Array, default: () => [] },
    users: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
});

const tab = ref('roles');
const search = ref('');

const moduleLabel = (module) => String(module || '').replace(/[_-]/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());

const filteredModules = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (!term) return props.permissions;

    return props.permissions
        .map((module) => ({
            ...module,
            items: module.items.filter((item) => item.name.toLowerCase().includes(term) || item.slug.toLowerCase().includes(term)),
        }))
        .filter((module) => module.items.length > 0);
});

const defaultRoleId = computed(() => props.roles.find((role) => role.slug === 'manager')?.id || props.roles[0]?.id || '');
const selectedRoleId = ref(defaultRoleId.value);
const selectedRole = computed(() => props.roles.find((role) => role.id === Number(selectedRoleId.value)) || null);
const isSuperAdminRole = computed(() => selectedRole.value?.slug === 'super_admin');

const roleForm = useForm({ permissions: [] });

function syncRoleForm() {
    roleForm.clearErrors();
    roleForm.permissions = selectedRole.value ? [...selectedRole.value.permissions] : [];
}

watch(selectedRoleId, syncRoleForm, { immediate: true });

function hasPermission(slug) {
    return roleForm.permissions.includes(slug);
}

function togglePermission(slug, checked) {
    const set = new Set(roleForm.permissions);

    if (checked) {
        set.add(slug);
    } else {
        set.delete(slug);
    }

    roleForm.permissions = [...set];
}

function selectAllModule(module, checked) {
    const set = new Set(roleForm.permissions);
    module.items.forEach((item) => (checked ? set.add(item.slug) : set.delete(item.slug)));
    roleForm.permissions = [...set];
}

function saveRole() {
    roleForm.put(route('permissions.roles.update', selectedRoleId.value), { preserveScroll: true });
}

const defaultUserId = computed(() => props.users[0]?.id || '');
const selectedUserId = ref(defaultUserId.value);
const selectedUser = computed(() => props.users.find((user) => user.id === Number(selectedUserId.value)) || null);
const isSuperAdminUser = computed(() => selectedUser.value?.role_slug === 'super_admin');

const selectedUserRole = computed(() =>
    selectedUser.value ? props.roles.find((role) => role.slug === selectedUser.value.role_slug) || null : null,
);

const overrides = reactive({});
const userForm = useForm({ allow: [], deny: [] });

function syncUserForm() {
    Object.keys(overrides).forEach((key) => delete overrides[key]);
    userForm.clearErrors();

    if (!selectedUser.value) return;

    Object.entries(selectedUser.value.overrides || {}).forEach(([slug, effect]) => {
        overrides[slug] = effect;
    });
}

watch(selectedUserId, syncUserForm, { immediate: true });

const effectiveCount = computed(() => {
    if (!selectedUser.value) return 0;
    if (isSuperAdminUser.value) return props.permissions.reduce((sum, module) => sum + module.items.length, 0);

    const base = new Set(selectedUserRole.value?.permissions || []);
    Object.entries(overrides).forEach(([slug, effect]) => {
        if (effect === 'allow') base.add(slug);
        if (effect === 'deny') base.delete(slug);
    });

    return base.size;
});

function roleHas(slug) {
    return selectedUserRole.value?.permissions.includes(slug) || false;
}

function saveUser() {
    const allow = [];
    const deny = [];

    Object.entries(overrides).forEach(([slug, effect]) => {
        if (effect === 'allow') allow.push(slug);
        if (effect === 'deny') deny.push(slug);
    });

    userForm.allow = allow;
    userForm.deny = deny;
    userForm.put(route('permissions.users.update', selectedUserId.value), { preserveScroll: true });
}
</script>

<template>
    <Head title="Permissions" />
    <AppLayout>
        <PageHeader title="Permissions" subtitle="Control what each role can do and fine-tune access for individual users.">
            <template #actions>
                <div class="flex items-center gap-1 rounded-lg border border-line bg-surface p-1">
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 text-xs font-semibold transition"
                        :class="tab === 'roles' ? 'bg-brand-600 text-white' : 'text-ink-muted hover:text-ink'"
                        @click="tab = 'roles'"
                    >
                        Role permissions
                    </button>
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 text-xs font-semibold transition"
                        :class="tab === 'users' ? 'bg-brand-600 text-white' : 'text-ink-muted hover:text-ink'"
                        @click="tab = 'users'"
                    >
                        User overrides
                    </button>
                </div>
            </template>
        </PageHeader>

        <div class="relative mb-4 max-w-sm">
            <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-soft" />
            <input v-model="search" type="search" class="field pl-9" placeholder="Filter permissions" aria-label="Filter permissions" />
        </div>

        <div v-if="tab === 'roles'" class="grid gap-5 lg:grid-cols-4">
            <Card title="Roles">
                <div class="space-y-2">
                    <button
                        v-for="role in roles"
                        :key="role.id"
                        type="button"
                        class="w-full rounded-xl border px-3 py-2.5 text-left text-sm transition"
                        :class="Number(selectedRoleId) === role.id ? 'border-brand-500 bg-brand-50 dark:bg-brand-500/10' : 'border-line hover:bg-surface-muted'"
                        @click="selectedRoleId = role.id"
                    >
                        <span class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-ink">{{ role.name }}</span>
                            <Badge :variant="role.slug === 'super_admin' ? 'danger' : role.slug === 'manager' ? 'info' : 'brand'">{{ role.permissions.length }}</Badge>
                        </span>
                        <span class="mt-0.5 block text-xs text-ink-muted">{{ role.is_system ? 'System role' : 'Custom role' }}</span>
                    </button>
                </div>
            </Card>

            <Card class="lg:col-span-3" :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <ShieldCheck class="h-4 w-4 text-ink-muted" /> {{ selectedRole?.name || 'Role' }} permissions
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">
                            {{ isSuperAdminRole ? 'Super Admin always has unrestricted access.' : 'Changes apply to every user assigned this role.' }}
                        </p>
                    </div>
                </template>
                <template #actions>
                    <Button v-if="canManage && !isSuperAdminRole" size="sm" :loading="roleForm.processing" @click="saveRole">Save permissions</Button>
                </template>

                <div v-if="isSuperAdminRole" class="m-5 flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-500/20 dark:bg-rose-500/10 dark:text-rose-200">
                    <Lock class="mt-0.5 h-4 w-4 shrink-0" />
                    <p>Super Admin bypasses permission checks entirely. To restrict someone, assign them the Manager or Cashier role instead.</p>
                </div>

                <div class="divide-y divide-line">
                    <div v-for="module in filteredModules" :key="module.module" class="p-4">
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-ink-soft">{{ moduleLabel(module.module) }}</h3>
                            <button
                                type="button"
                                class="text-xs font-medium text-brand-700 hover:underline disabled:opacity-40 dark:text-brand-400"
                                :disabled="!canManage || isSuperAdminRole"
                                @click="selectAllModule(module, !module.items.every((item) => hasPermission(item.slug)))"
                            >
                                {{ module.items.every((item) => hasPermission(item.slug)) ? 'Clear all' : 'Select all' }}
                            </button>
                        </div>
                        <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            <label
                                v-for="permission in module.items"
                                :key="permission.slug"
                                class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-line px-3 py-2 text-sm transition"
                                :class="isSuperAdminRole ? 'bg-surface-muted/50' : 'hover:bg-surface-muted'"
                            >
                                <input
                                    type="checkbox"
                                    class="mt-0.5 h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500"
                                    :checked="isSuperAdminRole || hasPermission(permission.slug)"
                                    :disabled="!canManage || isSuperAdminRole"
                                    @change="togglePermission(permission.slug, $event.target.checked)"
                                />
                                <span>
                                    <span class="block font-medium text-ink">{{ permission.name }}</span>
                                    <span class="block text-xs text-ink-muted">{{ permission.slug }}</span>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <EmptyState v-if="!filteredModules.length" :icon="ShieldCheck" title="No permissions match" description="Try a different filter term." />
            </Card>
        </div>

        <div v-else class="grid gap-5 lg:grid-cols-4">
            <Card title="Users">
                <div class="max-h-[32rem] space-y-2 overflow-y-auto scrollbar-slim">
                    <button
                        v-for="user in users"
                        :key="user.id"
                        type="button"
                        class="w-full rounded-xl border px-3 py-2.5 text-left text-sm transition"
                        :class="Number(selectedUserId) === user.id ? 'border-brand-500 bg-brand-50 dark:bg-brand-500/10' : 'border-line hover:bg-surface-muted'"
                        @click="selectedUserId = user.id"
                    >
                        <span class="block truncate font-semibold text-ink">{{ user.name }}</span>
                        <span class="mt-0.5 block truncate text-xs text-ink-muted">{{ user.role || 'No role' }} · {{ user.email }}</span>
                        <span v-if="Object.keys(user.overrides || {}).length" class="mt-1 inline-block text-[10px] font-semibold text-amber-600 dark:text-amber-400">
                            {{ Object.keys(user.overrides).length }} override(s)
                        </span>
                    </button>
                </div>
            </Card>

            <Card class="lg:col-span-3" :padded="false">
                <template #header>
                    <div>
                        <h2 class="flex items-center gap-2 font-display text-base font-semibold text-ink">
                            <Users class="h-4 w-4 text-ink-muted" /> {{ selectedUser?.name || 'User' }} overrides
                        </h2>
                        <p class="mt-0.5 text-sm text-ink-muted">
                            Role: {{ selectedUser?.role || 'None' }} · {{ effectiveCount }} effective permission(s). Overrides win over the role.
                        </p>
                    </div>
                </template>
                <template #actions>
                    <Button v-if="canManage && !isSuperAdminUser" size="sm" :loading="userForm.processing" @click="saveUser">Save overrides</Button>
                </template>

                <div v-if="isSuperAdminUser" class="m-5 flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-500/20 dark:bg-rose-500/10 dark:text-rose-200">
                    <Lock class="mt-0.5 h-4 w-4 shrink-0" />
                    <p>Super Admin access cannot be overridden. Change this user's role to apply granular permissions.</p>
                </div>

                <div class="divide-y divide-line">
                    <div v-for="module in filteredModules" :key="module.module" class="p-4">
                        <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-ink-soft">{{ moduleLabel(module.module) }}</h3>
                        <div class="space-y-2">
                            <div v-for="permission in module.items" :key="permission.slug" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line px-3 py-2">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-ink">{{ permission.name }}</p>
                                    <p class="text-xs text-ink-muted">{{ permission.slug }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <Badge :variant="roleHas(permission.slug) ? 'brand' : 'neutral'">{{ roleHas(permission.slug) ? 'Role allows' : 'Role denies' }}</Badge>
                                    <select
                                        v-model="overrides[permission.slug]"
                                        class="field w-auto py-1.5 text-xs"
                                        :disabled="!canManage || isSuperAdminUser"
                                        :aria-label="`Override for ${permission.name}`"
                                    >
                                        <option value="">Inherit</option>
                                        <option value="allow">Allow</option>
                                        <option value="deny">Deny</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <EmptyState v-if="!filteredModules.length" :icon="ShieldCheck" title="No permissions match" description="Try a different filter term." />
            </Card>
        </div>

        <div class="mt-5 flex items-start gap-2 rounded-xl border border-line bg-surface px-4 py-3 text-xs text-ink-muted">
            <Info class="mt-0.5 h-4 w-4 shrink-0" />
            <p>Backend policies and middleware enforce every permission. Hiding a page in the sidebar is not a security control on its own.</p>
        </div>
    </AppLayout>
</template>
