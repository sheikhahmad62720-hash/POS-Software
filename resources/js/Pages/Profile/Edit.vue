<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Card from '@/Components/ui/Card.vue';
import Input from '@/Components/ui/Input.vue';
import Button from '@/Components/ui/Button.vue';
import { useAuth } from '@/lib/format';

const page = usePage();
const { user } = useAuth();

const profileForm = useForm({
    name: user.value?.name || '',
    email: user.value?.email || '',
    phone: user.value?.phone || '',
});

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function saveProfile() {
    profileForm.put(route('profile.update'), { preserveScroll: true });
}

function savePassword() {
    passwordForm.put(route('profile.password'), {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
    });
}
</script>

<template>
    <Head title="My Profile" />
    <AppLayout>
        <PageHeader title="My profile" subtitle="Manage your identity and account security." />

        <div class="grid gap-5 lg:grid-cols-2">
            <Card title="Personal information" description="This name appears on receipts and audit trails.">
                <form class="space-y-4" @submit.prevent="saveProfile">
                    <Input v-model="profileForm.name" label="Full name" :error="profileForm.errors.name" required />
                    <Input v-model="profileForm.email" type="email" label="Email address" :error="profileForm.errors.email" required />
                    <Input v-model="profileForm.phone" label="Phone" :error="profileForm.errors.phone" />
                    <div class="rounded-lg bg-surface-muted p-3 text-xs text-ink-muted">
                        Role: <span class="font-semibold text-ink">{{ user?.role?.name }}</span> · Permissions are managed by your Super Admin.
                    </div>
                    <div class="flex justify-end">
                        <Button type="submit" :loading="profileForm.processing">Save profile</Button>
                    </div>
                </form>
            </Card>

            <Card title="Change password" description="Use at least 8 characters with letters and numbers.">
                <form class="space-y-4" @submit.prevent="savePassword">
                    <Input v-model="passwordForm.current_password" type="password" label="Current password" :error="passwordForm.errors.current_password" required />
                    <Input v-model="passwordForm.password" type="password" label="New password" :error="passwordForm.errors.password" required />
                    <Input v-model="passwordForm.password_confirmation" type="password" label="Confirm new password" required />
                    <div class="flex justify-end">
                        <Button type="submit" variant="dark" :loading="passwordForm.processing">Update password</Button>
                    </div>
                </form>
            </Card>
        </div>
    </AppLayout>
</template>
