<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { computed } from 'vue';
import { ArrowLeft, Ban, FileQuestion, LockKeyhole, ServerCrash, TimerOff } from 'lucide-vue-next';

const props = defineProps({
    status: { type: Number, required: true },
});

const details = computed(() => {
    const map = {
        403: { title: 'Access denied', message: 'You do not have permission to view this page. If you believe this is a mistake, contact your Super Admin.', icon: LockKeyhole },
        404: { title: 'Page not found', message: 'The page you are looking for does not exist or may have been moved.', icon: FileQuestion },
        419: { title: 'Session expired', message: 'Your security token expired. Please refresh the page and try again.', icon: TimerOff },
        429: { title: 'Too many requests', message: 'Please slow down and try again in a moment.', icon: Ban },
        500: { title: 'Something went wrong', message: 'An unexpected error occurred. The issue has been logged for investigation.', icon: ServerCrash },
        503: { title: 'Service unavailable', message: 'Shop 365 is briefly unavailable for maintenance. Please try again shortly.', icon: ServerCrash },
    };

    return map[props.status] || map[500];
});
</script>

<template>
    <Head :title="details.title" />
    <div class="flex min-h-screen items-center justify-center bg-surface-muted px-4">
        <div class="w-full max-w-md rounded-2xl border border-line bg-surface p-8 text-center shadow-card">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-rose-50 text-rose-500 dark:bg-rose-500/10">
                <component :is="details.icon" class="h-7 w-7" />
            </div>
            <p class="mt-5 font-display text-4xl font-bold text-ink">{{ status }}</p>
            <h1 class="mt-1 font-display text-xl font-semibold text-ink">{{ details.title }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-ink-muted">{{ details.message }}</p>
            <Link :href="route('dashboard')" class="btn mt-6 h-10 w-full bg-brand-600 text-sm text-white hover:bg-brand-700">
                <ArrowLeft class="h-4 w-4" /> Back to dashboard
            </Link>
        </div>
    </div>
</template>
