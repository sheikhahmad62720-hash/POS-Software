<script setup>
import { onBeforeUnmount, reactive, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { CheckCircle2, AlertTriangle, Info, X } from 'lucide-vue-next';

const page = usePage();
const toasts = reactive([]);
let counter = 0;

const styles = {
    success: {
        icon: CheckCircle2,
        classes: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-950 dark:text-emerald-100',
        iconClass: 'text-emerald-500',
    },
    error: {
        icon: AlertTriangle,
        classes: 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-500/30 dark:bg-rose-950 dark:text-rose-100',
        iconClass: 'text-rose-500',
    },
    info: {
        icon: Info,
        classes: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-500/30 dark:bg-sky-950 dark:text-sky-100',
        iconClass: 'text-sky-500',
    },
};

function push(type, message) {
    if (!message) return;
    const id = ++counter;
    toasts.push({ id, type, message });
    setTimeout(() => remove(id), 4800);
}

function remove(id) {
    const index = toasts.findIndex((toast) => toast.id === id);
    if (index !== -1) toasts.splice(index, 1);
}

watch(
    () => page.props.flash,
    (flash) => {
        if (!flash) return;
        push('success', flash.success);
        push('error', flash.error);
        push('info', flash.info);
    },
    { immediate: true, deep: true },
);

onBeforeUnmount(() => {
    toasts.splice(0);
});
</script>

<template>
    <Teleport to="body">
        <div class="pointer-events-none fixed inset-x-0 bottom-4 z-[100] flex flex-col items-center gap-2 px-4 sm:inset-x-auto sm:right-4 sm:items-end">
            <TransitionGroup
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="translate-y-2 opacity-0"
                enter-to-class="translate-y-0 opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="translate-y-1 opacity-0"
            >
                <div
                    v-for="toast in toasts"
                    :key="toast.id"
                    class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl border px-4 py-3 shadow-raised"
                    :class="styles[toast.type]?.classes"
                >
                    <component :is="styles[toast.type]?.icon || Info" class="mt-0.5 h-5 w-5 shrink-0" :class="styles[toast.type]?.iconClass" />
                    <p class="flex-1 text-sm font-medium leading-snug">{{ toast.message }}</p>
                    <button type="button" class="rounded p-0.5 opacity-60 transition hover:opacity-100" @click="remove(toast.id)">
                        <X class="h-4 w-4" />
                    </button>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>
