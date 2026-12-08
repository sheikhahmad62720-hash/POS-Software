<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { ArrowLeft, Info, Save } from 'lucide-vue-next';

const props = defineProps({
    user: { type: Object, required: true },
    roles: { type: Array, default: () => [] },
});

const form = useForm({
    name: props.user.name || '',
    email: props.user.email || '',
    phone: props.user.phone || '',
    role_id: props.user.role_id || '',
    is_active: props.user.is_active,
});

const isSelf = computed(() => false);

function submit() {
    form.put(route('users.update', props.user.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Edit ${user.name}`" />
    <AppLayout>
        <PageHeader
            :title="`Edit ${user.name}`"
            subtitle="Update account details, role and status."
            :breadcrumbs="[{ label: 'Users', href: route('users.index') }, { label: user.name }]"
        >
            <template #actions>
                <Button variant="secondary" size="sm" :href="route('users.index')">
                    <template #icon><ArrowLeft class="h-4 w-4" /></template>
                    Back to users
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-5 lg:grid-cols-3">
            <Card class="lg:col-span-2" title="Account details">
                <form class="space-y-4" @submit.prevent="submit">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <Input v-model="form.name" label="Full name" :error="form.errors.name" required />
                        <Input v-model="form.email" type="email" label="Email" :error="form.errors.email" required />
                        <Input v-model="form.phone" label="Phone" :error="form.errors.phone" />
                        <div>
                            <label class="field-label" for="edit-user-role">Role <span class="text-rose-500">*</span></label>
                            <select id="edit-user-role" v-model="form.role_id" class="field" :class="form.errors.role_id ? 'field-error' : ''">
                                <option value="">Select role</option>
                                <option v-for="role in roles" :key="role.id" :value="role.id">{{ role.name }}</option>
                            </select>
                            <p v-if="form.errors.role_id" class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ form.errors.role_id }}</p>
                        </div>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-ink">
                        <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500" />
                        Active account
                    </label>
                    <div class="flex justify-end gap-2 border-t border-line pt-4">
                        <Button variant="secondary" :href="route('users.index')">Cancel</Button>
                        <Button type="submit" :loading="form.processing">
                            <template #icon><Save class="h-4 w-4" /></template>
                            Save changes
                        </Button>
                    </div>
                </form>
            </Card>

            <div class="space-y-5">
                <div class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-800 dark:border-sky-500/20 dark:bg-sky-500/10 dark:text-sky-200">
                    <p class="flex items-center gap-2 font-semibold"><Info class="h-4 w-4" /> Permissions</p>
                    <p class="mt-1.5 leading-relaxed">
                        Effective permissions come from the selected role plus any per-user allow or deny overrides configured on the Permissions page.
                    </p>
                </div>
                <Card title="Password">
                    <p class="text-sm text-ink-muted">Passwords are reset from the users list using the Password action.</p>
                    <Button class="mt-3" variant="secondary" size="sm" :href="route('users.index')">Go to users list</Button>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
