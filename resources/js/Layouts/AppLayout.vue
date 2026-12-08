<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { useAuth } from '@/lib/format';
import {
    AlertTriangle,
    Boxes,
    Building2,
    CalendarClock,
    ChevronDown,
    ChevronLeft,
    Clock3,
    CreditCard,
    LayoutDashboard,
    LogOut,
    Menu,
    Moon,
    Package,
    PackageSearch,
    PanelLeftClose,
    PanelLeftOpen,
    ReceiptText,
    RotateCcw,
    ScanBarcode,
    Search,
    Settings,
    ShieldCheck,
    ShoppingBag,
    Store,
    Sun,
    Truck,
    UserCog,
    Users,
    Wallet,
    X,
} from 'lucide-vue-next';

const page = usePage();
const { user, can, canAny, isSuperAdmin } = useAuth();

const mobileOpen = ref(false);
const collapsed = ref(localStorage.getItem('shop365-sidebar') === 'collapsed');
const dark = ref(document.documentElement.classList.contains('dark'));
const userMenu = ref(false);
const alertsMenu = ref(false);

const navSections = computed(() =>
    [
        {
            label: 'Overview',
            items: [{ label: 'Dashboard', href: route('dashboard'), icon: LayoutDashboard, permission: 'dashboard.view' }],
        },
        {
            label: 'Selling',
            items: [
                { label: 'POS Terminal', href: route('pos.index'), icon: ScanBarcode, permission: 'pos.access' },
                { label: 'Sales', href: route('sales.index'), icon: ReceiptText, any: ['sales.view', 'sales.view_own'] },
                { label: 'Sales Returns', href: route('returns.index'), icon: RotateCcw, permission: 'sales.return' },
                { label: 'Cash Shifts', href: route('shifts.index'), icon: Clock3, any: ['shifts.view', 'shifts.manage', 'shifts.open'] },
            ],
        },
        {
            label: 'Catalogue',
            items: [
                { label: 'Products', href: route('products.index'), icon: Package, permission: 'products.view' },
                { label: 'Categories', href: route('categories.index'), icon: Boxes, permission: 'categories.view' },
                { label: 'Units', href: route('units.index'), icon: ShoppingBag, permission: 'units.view' },
            ],
        },
        {
            label: 'Stock & Supply',
            items: [
                { label: 'Inventory', href: route('inventory.index'), icon: PackageSearch, permission: 'inventory.view' },
                { label: 'Purchases', href: route('purchases.index'), icon: Truck, permission: 'purchases.view' },
                { label: 'Suppliers', href: route('suppliers.index'), icon: Building2, permission: 'suppliers.view' },
            ],
        },
        {
            label: 'Customers',
            items: [
                { label: 'Customers', href: route('customers.index'), icon: Users, permission: 'customers.view' },
            ],
        },
        {
            label: 'Finance',
            items: [
                { label: 'Expenses', href: route('expenses.index'), icon: Wallet, permission: 'expenses.view' },
                { label: 'Reports', href: route('reports.index'), icon: CalendarClock, permission: 'reports.view' },
            ],
        },
        {
            label: 'Administration',
            items: [
                { label: 'Users', href: route('users.index'), icon: UserCog, permission: 'users.view' },
                { label: 'Permissions', href: route('permissions.index'), icon: ShieldCheck, permission: 'permissions.manage' },
                { label: 'Settings', href: route('settings.index'), icon: Settings, permission: 'settings.manage' },
                { label: 'Audit Logs', href: route('audit.index'), icon: ShieldCheck, permission: 'audit.view' },
            ],
        },
    ]
        .map((section) => ({
            ...section,
            items: section.items.filter((item) => (item.permission ? can(item.permission) : canAny(item.any || []))),
        }))
        .filter((section) => section.items.length > 0),
);

const flatItems = computed(() => navSections.value.flatMap((section) => section.items));

const currentItem = computed(() => {
    const url = page.url.split('?')[0];
    return [...flatItems.value]
        .sort((a, b) => b.href.length - a.href.length)
        .find((item) => url === item.href || url.startsWith(item.href + '/'));
});

const alertCount = computed(() => {
    const notifications = page.props.notifications || {};
    return (notifications.low_stock || 0) + (notifications.out_of_stock || 0) + (notifications.expiring || 0);
});

const breadcrumbs = computed(() => {
    const url = page.url.split('?')[0];
    const segments = url.split('/').filter(Boolean);
    const crumbs = [{ label: 'Shop 365', href: route('dashboard') }];

    if (segments.length === 0 || segments[0] === 'dashboard') {
        crumbs.push({ label: 'Dashboard' });
        return crumbs;
    }

    if (currentItem.value) {
        crumbs.push({ label: currentItem.value.label, href: currentItem.value.href });
    } else {
        crumbs.push({ label: segments[0].replace(/-/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()) });
    }

    if (segments.length > 1) {
        crumbs.push({ label: decodeURIComponent(segments[1]).replace(/-/g, ' ') });
    }

    return crumbs;
});

function isActive(item) {
    const url = page.url.split('?')[0];
    return url === item.href || url.startsWith(item.href + '/');
}

function toggleSidebar() {
    collapsed.value = !collapsed.value;
    localStorage.setItem('shop365-sidebar', collapsed.value ? 'collapsed' : 'expanded');
}

function toggleTheme() {
    dark.value = !dark.value;
    document.documentElement.classList.toggle('dark', dark.value);
    localStorage.setItem('shop365-theme', dark.value ? 'dark' : 'light');
}

function logout() {
    router.post(route('logout'));
}

function openProfile() {
    userMenu.value = false;
    router.visit(route('profile.edit'));
}

function closeMenus(event) {
    if (!event.target.closest('[data-dropdown]')) {
        userMenu.value = false;
        alertsMenu.value = false;
    }
}

onMounted(() => document.addEventListener('click', closeMenus));
onBeforeUnmount(() => document.removeEventListener('click', closeMenus));
</script>

<template>
    <div class="min-h-screen bg-surface-muted">
        <!-- Mobile overlay -->
        <Transition
            enter-active-class="transition-opacity duration-200"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-150"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="mobileOpen" class="fixed inset-0 z-40 bg-slate-950/50 backdrop-blur-sm lg:hidden" @click="mobileOpen = false" />
        </Transition>

        <!-- Sidebar -->
        <aside
            class="fixed inset-y-0 left-0 z-50 flex flex-col bg-[var(--sidebar-bg)] transition-all duration-200 lg:translate-x-0"
            :class="[
                mobileOpen ? 'translate-x-0' : '-translate-x-full',
                collapsed ? 'w-[76px]' : 'w-[264px]',
            ]"
        >
            <div class="flex h-16 shrink-0 items-center justify-between px-4">
                <Link :href="route('dashboard')" class="flex min-w-0 items-center gap-2.5">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-500 font-display text-[13px] font-bold text-white shadow-lg shadow-brand-900/40">
                        365
                    </div>
                    <div v-if="!collapsed" class="min-w-0">
                        <p class="truncate font-display text-[15px] font-bold text-white">{{ page.props.settings?.business?.name || 'Shop 365' }}</p>
                        <p class="truncate text-[10px] font-medium uppercase tracking-[0.14em] text-white/40">Mart Management</p>
                    </div>
                </Link>
                <button class="rounded-lg p-1.5 text-white/60 hover:bg-white/10 hover:text-white lg:hidden" @click="mobileOpen = false">
                    <X class="h-5 w-5" />
                </button>
            </div>

            <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-4 scrollbar-slim">
                <div v-for="section in navSections" :key="section.label">
                    <p v-if="!collapsed" class="mb-1.5 px-2.5 text-[10px] font-semibold uppercase tracking-[0.14em] text-white/35">{{ section.label }}</p>
                    <div class="space-y-0.5">
                        <Link
                            v-for="item in section.items"
                            :key="item.href"
                            :href="item.href"
                            :title="collapsed ? item.label : null"
                            class="group flex items-center gap-3 rounded-lg px-2.5 py-2.5 text-[13px] font-medium transition-colors"
                            :class="isActive(item)
                                ? 'bg-brand-500/15 text-white shadow-[inset_2px_0_0_0_#10b981]'
                                : 'text-[var(--sidebar-ink-muted)] hover:bg-white/5 hover:text-white'"
                        >
                            <component :is="item.icon" class="h-[18px] w-[18px] shrink-0" :class="isActive(item) ? 'text-brand-400' : 'text-white/45 group-hover:text-white/80'" />
                            <span v-if="!collapsed" class="truncate">{{ item.label }}</span>
                            <span v-if="!collapsed && item.label === 'POS Terminal'" class="ml-auto rounded-md bg-brand-500/20 px-1.5 py-0.5 text-[10px] font-bold uppercase text-brand-300">F2</span>
                        </Link>
                    </div>
                </div>
            </nav>

            <div class="shrink-0 border-t border-white/10 p-3">
                <button
                    class="hidden w-full items-center gap-2 rounded-lg px-2.5 py-2 text-xs font-medium text-white/50 transition hover:bg-white/5 hover:text-white lg:flex"
                    @click="toggleSidebar"
                >
                    <PanelLeftClose v-if="!collapsed" class="h-4 w-4" />
                    <PanelLeftOpen v-else class="h-4 w-4" />
                    <span v-if="!collapsed">Collapse sidebar</span>
                </button>
                <div v-if="!collapsed" class="mt-2 flex items-center gap-2.5 rounded-xl bg-white/5 p-2.5">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-500/20 text-xs font-bold text-brand-300">
                        {{ user?.name?.split(' ').map((p) => p[0]).slice(0, 2).join('') }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-semibold text-white">{{ user?.name }}</p>
                        <p class="truncate text-[10px] text-white/40">{{ user?.role?.name || 'Staff' }}</p>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Content -->
        <div class="flex min-h-screen flex-col transition-all duration-200" :class="collapsed ? 'lg:pl-[76px]' : 'lg:pl-[264px]'">
            <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-line bg-surface/90 px-4 backdrop-blur-md sm:px-6">
                <button class="rounded-lg p-2 text-ink-muted hover:bg-surface-muted hover:text-ink lg:hidden" @click="mobileOpen = true">
                    <Menu class="h-5 w-5" />
                </button>

                <div class="hidden min-w-0 flex-1 items-center gap-1.5 text-sm sm:flex">
                    <template v-for="(crumb, index) in breadcrumbs" :key="index">
                        <ChevronLeft v-if="index > 0" class="h-3 w-3 rotate-180 text-ink-soft" />
                        <Link v-if="crumb.href && index < breadcrumbs.length - 1" :href="crumb.href" class="truncate text-ink-muted transition hover:text-ink">{{ crumb.label }}</Link>
                        <span v-else class="truncate font-medium text-ink">{{ crumb.label }}</span>
                    </template>
                </div>

                <div class="ml-auto flex items-center gap-1.5 sm:gap-2">
                    <Link
                        v-if="can('pos.access')"
                        :href="route('pos.index')"
                        class="hidden h-9 items-center gap-2 rounded-lg bg-brand-600 px-3 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-700 sm:inline-flex"
                    >
                        <ScanBarcode class="h-4 w-4" /> Open POS
                    </Link>

                    <Link
                        v-if="can('products.view')"
                        :href="route('products.index')"
                        class="hidden h-9 w-9 items-center justify-center rounded-lg text-ink-muted transition hover:bg-surface-muted hover:text-ink md:flex"
                        title="Product search"
                    >
                        <Search class="h-4.5 w-4.5" />
                    </Link>

                    <button
                        class="flex h-9 w-9 items-center justify-center rounded-lg text-ink-muted transition hover:bg-surface-muted hover:text-ink"
                        :title="dark ? 'Switch to light mode' : 'Switch to dark mode'"
                        @click="toggleTheme"
                    >
                        <Sun v-if="dark" class="h-4.5 w-4.5" />
                        <Moon v-else class="h-4.5 w-4.5" />
                    </button>

                    <div class="relative" data-dropdown>
                        <button
                            class="relative flex h-9 w-9 items-center justify-center rounded-lg text-ink-muted transition hover:bg-surface-muted hover:text-ink"
                            @click.stop="alertsMenu = !alertsMenu; userMenu = false"
                        >
                            <AlertTriangle class="h-4.5 w-4.5" />
                            <span v-if="alertCount > 0" class="absolute right-1.5 top-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[9px] font-bold text-white">
                                {{ alertCount > 99 ? '99+' : alertCount }}
                            </span>
                        </button>
                        <Transition
                            enter-active-class="transition duration-150 ease-out"
                            enter-from-class="opacity-0 -translate-y-1"
                            enter-to-class="opacity-100 translate-y-0"
                            leave-active-class="transition duration-100"
                            leave-from-class="opacity-100"
                            leave-to-class="opacity-0"
                        >
                            <div v-if="alertsMenu" class="absolute right-0 mt-2 w-72 overflow-hidden rounded-xl border border-line bg-surface shadow-raised">
                                <div class="border-b border-line px-4 py-3">
                                    <p class="text-sm font-semibold text-ink">Inventory alerts</p>
                                    <p class="text-xs text-ink-muted">Live counts from current stock</p>
                                </div>
                                <div class="divide-y divide-line">
                                    <Link :href="route('inventory.index', { filter: 'low' })" class="flex items-center justify-between px-4 py-3 text-sm transition hover:bg-surface-muted" @click="alertsMenu = false">
                                        <span class="flex items-center gap-2 text-ink"><Package class="h-4 w-4 text-amber-500" /> Low stock</span>
                                        <span class="font-semibold text-ink">{{ page.props.notifications?.low_stock ?? 0 }}</span>
                                    </Link>
                                    <Link :href="route('inventory.index', { filter: 'out' })" class="flex items-center justify-between px-4 py-3 text-sm transition hover:bg-surface-muted" @click="alertsMenu = false">
                                        <span class="flex items-center gap-2 text-ink"><PackageSearch class="h-4 w-4 text-rose-500" /> Out of stock</span>
                                        <span class="font-semibold text-ink">{{ page.props.notifications?.out_of_stock ?? 0 }}</span>
                                    </Link>
                                    <Link :href="route('inventory.index', { filter: 'expiring' })" class="flex items-center justify-between px-4 py-3 text-sm transition hover:bg-surface-muted" @click="alertsMenu = false">
                                        <span class="flex items-center gap-2 text-ink"><CalendarClock class="h-4 w-4 text-sky-500" /> Expiring soon</span>
                                        <span class="font-semibold text-ink">{{ page.props.notifications?.expiring ?? 0 }}</span>
                                    </Link>
                                </div>
                                <div v-if="isSuperAdmin" class="border-t border-line bg-surface-muted/50 px-4 py-2">
                                    <Link :href="route('inventory.index')" class="text-xs font-medium text-brand-700 hover:underline dark:text-brand-400" @click="alertsMenu = false">Open inventory →</Link>
                                </div>
                            </div>
                        </Transition>
                    </div>

                    <div class="relative" data-dropdown>
                        <button
                            class="flex items-center gap-2 rounded-lg p-1 pr-1.5 transition hover:bg-surface-muted"
                            @click.stop="userMenu = !userMenu; alertsMenu = false"
                        >
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">
                                {{ user?.name?.split(' ').map((p) => p[0]).slice(0, 2).join('') }}
                            </span>
                            <span class="hidden text-left sm:block">
                                <span class="block max-w-[130px] truncate text-xs font-semibold text-ink">{{ user?.name }}</span>
                                <span class="block text-[10px] text-ink-muted">{{ user?.role?.name || 'Staff' }}</span>
                            </span>
                            <ChevronDown class="hidden h-3.5 w-3.5 text-ink-soft sm:block" />
                        </button>
                        <Transition
                            enter-active-class="transition duration-150 ease-out"
                            enter-from-class="opacity-0 -translate-y-1"
                            enter-to-class="opacity-100 translate-y-0"
                            leave-active-class="transition duration-100"
                            leave-from-class="opacity-100"
                            leave-to-class="opacity-0"
                        >
                            <div v-if="userMenu" class="absolute right-0 mt-2 w-60 overflow-hidden rounded-xl border border-line bg-surface shadow-raised">
                                <div class="border-b border-line px-4 py-3">
                                    <p class="truncate text-sm font-semibold text-ink">{{ user?.name }}</p>
                                    <p class="truncate text-xs text-ink-muted">{{ user?.email }}</p>
                                    <span class="mt-2 inline-flex rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-semibold text-brand-700 dark:bg-brand-500/10 dark:text-brand-300">{{ user?.role?.name }}</span>
                                </div>
                                <button class="flex w-full items-center gap-2.5 px-4 py-2.5 text-sm text-ink transition hover:bg-surface-muted" @click="openProfile">
                                    <UserCog class="h-4 w-4 text-ink-muted" /> My profile
                                </button>
                                <Link v-if="canAny(['shifts.view', 'shifts.manage'])" :href="route('shifts.index')" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-ink transition hover:bg-surface-muted" @click="userMenu = false">
                                    <Clock3 class="h-4 w-4 text-ink-muted" /> My shifts
                                </Link>
                                <button class="flex w-full items-center gap-2.5 border-t border-line px-4 py-2.5 text-sm text-rose-600 transition hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10" @click="logout">
                                    <LogOut class="h-4 w-4" /> Sign out
                                </button>
                            </div>
                        </Transition>
                    </div>
                </div>
            </header>

            <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
                <div class="mx-auto w-full max-w-[1440px]">
                    <slot />
                </div>
            </main>

            <footer class="px-6 pb-6 pt-2 text-center text-[11px] text-ink-soft">
                Shop 365 · Smart Shopping, Smarter Management · {{ page.props.settings?.business?.currency || 'PKR' }}
            </footer>
        </div>
    </div>
</template>
