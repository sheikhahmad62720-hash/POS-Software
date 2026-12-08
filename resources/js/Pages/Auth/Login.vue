<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { ref } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Input from '@/Components/ui/Input.vue';
import Button from '@/Components/ui/Button.vue';
import { Mail, Lock, ArrowRight, AlertCircle } from 'lucide-vue-next';

defineProps({
    status: { type: String, default: null },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const showPassword = ref(false);

function submit() {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Sign in" />

    <GuestLayout title="Sign in to your workspace" subtitle="Use your staff credentials to access Shop 365.">
        <div v-if="status" class="mb-4 flex items-start gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
            <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
            {{ status }}
        </div>

        <form class="space-y-5" @submit.prevent="submit">
            <Input
                v-model="form.email"
                type="email"
                label="Email address"
                placeholder="you@shop365.local"
                :error="form.errors.email"
                autofocus
                required
                autocomplete="username"
            >
                <template #prefix><Mail class="h-4 w-4" /></template>
            </Input>

            <Input
                v-model="form.password"
                type="password"
                label="Password"
                placeholder="Enter your password"
                :error="form.errors.password"
                required
                autocomplete="current-password"
            >
                <template #prefix><Lock class="h-4 w-4" /></template>
            </Input>

            <div class="flex items-center justify-between">
                <label class="flex cursor-pointer items-center gap-2 text-sm text-ink-muted">
                    <input
                        v-model="form.remember"
                        type="checkbox"
                        class="h-4 w-4 rounded border-line text-brand-600 focus:ring-brand-500"
                    />
                    Keep me signed in
                </label>
                <span class="text-xs text-ink-soft">Protected by rate limiting</span>
            </div>

            <Button type="submit" size="lg" block :loading="form.processing">
                Sign in
                <ArrowRight v-if="!form.processing" class="h-4 w-4" />
            </Button>
        </form>

        <div class="mt-6 rounded-xl border border-line bg-surface-muted/60 p-3.5">
            <p class="text-xs font-semibold text-ink">Staff accounts</p>
            <p class="mt-1 text-[11px] leading-relaxed text-ink-muted">
                Ask your Super Admin to create or activate your account. Cashiers can sign in, open a cash shift and start billing immediately.
            </p>
        </div>
    </GuestLayout>
</template>
