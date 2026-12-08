<script setup>
import { onBeforeUnmount, onMounted, watch } from 'vue';
import { X } from 'lucide-vue-next';

const props = defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, default: null },
    description: { type: String, default: null },
    maxWidth: { type: String, default: 'md' },
    closeable: { type: Boolean, default: true },
});

const emit = defineEmits(['close']);

const widths = {
    sm: 'max-w-sm',
    md: 'max-w-lg',
    lg: 'max-w-2xl',
    xl: 'max-w-4xl',
    '2xl': 'max-w-6xl',
    full: 'max-w-[95vw]',
};

function close() {
    if (props.closeable) emit('close');
}

function onKeydown(event) {
    if (event.key === 'Escape' && props.show) close();
}

watch(
    () => props.show,
    (show) => {
        document.body.style.overflow = show ? 'hidden' : '';
    },
);

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    document.body.style.overflow = '';
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-100 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="show" class="fixed inset-0 z-50 flex items-end justify-center p-0 sm:items-center sm:p-4">
                <div class="absolute inset-0 bg-slate-950/50 backdrop-blur-[2px]" @click="close" />
                <div
                    class="relative w-full overflow-hidden rounded-t-2xl bg-surface shadow-pop sm:rounded-2xl"
                    :class="widths[maxWidth] || widths.md"
                >
                    <header v-if="title || $slots.header" class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                        <div>
                            <slot name="header">
                                <h3 class="font-display text-lg font-semibold text-ink">{{ title }}</h3>
                                <p v-if="description" class="mt-1 text-sm text-ink-muted">{{ description }}</p>
                            </slot>
                        </div>
                        <button
                            v-if="closeable"
                            type="button"
                            class="rounded-lg p-1.5 text-ink-muted transition hover:bg-surface-muted hover:text-ink"
                            aria-label="Close dialog"
                            @click="close"
                        >
                            <X class="h-5 w-5" />
                        </button>
                    </header>
                    <div class="max-h-[75vh] overflow-y-auto scrollbar-slim">
                        <slot />
                    </div>
                    <footer v-if="$slots.footer" class="flex flex-wrap items-center justify-end gap-2 border-t border-line bg-surface-muted/50 px-5 py-3.5">
                        <slot name="footer" />
                    </footer>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
