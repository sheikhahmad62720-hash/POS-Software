import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export function useFormat() {
    const page = usePage();

    const symbol = computed(() => page.props.settings?.business?.currency_symbol || 'Rs');
    const currency = computed(() => page.props.settings?.business?.currency || 'PKR');

    const money = (value, options = {}) => {
        const number = Number(value ?? 0);
        const formatted = number.toLocaleString('en-PK', {
            minimumFractionDigits: options.decimals ?? 2,
            maximumFractionDigits: options.decimals ?? 2,
        });

        return options.bare ? formatted : `${symbol.value} ${formatted}`;
    };

    const number = (value, decimals = 2) => {
        return Number(value ?? 0).toLocaleString('en-PK', {
            minimumFractionDigits: 0,
            maximumFractionDigits: decimals,
        });
    };

    const date = (value) => {
        if (!value) return '—';
        return new Date(value).toLocaleDateString('en-PK', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
        });
    };

    const dateTime = (value) => {
        if (!value) return '—';
        return new Date(value).toLocaleString('en-PK', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    };

    const time = (value) => {
        if (!value) return '—';
        return new Date(value).toLocaleTimeString('en-PK', {
            hour: '2-digit',
            minute: '2-digit',
        });
    };

    const initials = (name) => {
        return (name || '')
            .split(' ')
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part[0]?.toUpperCase())
            .join('');
    };

    return { money, number, date, dateTime, time, initials, symbol, currency };
}

export function useAuth() {
    const page = usePage();

    const user = computed(() => page.props.auth?.user ?? null);
    const isSuperAdmin = computed(() => user.value?.role?.slug === 'super_admin');
    const can = (permission) => {
        if (!user.value) return false;
        if (isSuperAdmin.value) return true;
        return (user.value.permissions || []).includes(permission);
    };
    const canAny = (permissions = []) => permissions.some((permission) => can(permission));

    return { user, isSuperAdmin, can, canAny };
}

export function useDebounce(fn, delay = 300) {
    let timer;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), delay);
    };
}
