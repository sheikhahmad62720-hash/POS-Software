<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { LoaderCircle } from 'lucide-vue-next';
import { buttonSizes, buttonVariants } from '@/lib/button';

const props = defineProps({
    href: { type: String, default: null },
    method: { type: String, default: 'get' },
    as: { type: String, default: null },
    type: { type: String, default: 'button' },
    variant: { type: String, default: 'primary' },
    size: { type: String, default: 'md' },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
    iconOnly: { type: Boolean, default: false },
});

const component = computed(() => {
    if (props.href) return Link;
    if (props.as) return props.as;
    return 'button';
});

const classes = computed(() => [
    'btn',
    buttonVariants[props.variant] || buttonVariants.primary,
    props.iconOnly ? 'h-10 w-10 p-0' : buttonSizes[props.size] || buttonSizes.md,
    props.block ? 'w-full' : '',
]);
</script>

<template>
    <component
        :is="component"
        :href="href"
        :method="href ? method : undefined"
        :type="href ? undefined : type"
        :disabled="disabled || loading"
        :class="classes"
        v-bind="$attrs"
    >
        <LoaderCircle v-if="loading" class="h-4 w-4 animate-spin" />
        <slot v-else name="icon" />
        <slot />
    </component>
</template>
