<script setup>
defineProps({
    title: { type: String, default: 'Welcome back' },
    subtitle: { type: String, default: null },
});
</script>

<template>
    <div class="flex min-h-screen">
        <div class="relative hidden w-1/2 overflow-hidden bg-[#07211c] lg:flex lg:flex-col lg:justify-between">
            <div class="absolute inset-0 opacity-40" style="background-image: radial-gradient(circle at 20% 20%, #10b981 0, transparent 45%), radial-gradient(circle at 80% 70%, #0d9488 0, transparent 40%);" />
            <div class="relative z-10 p-10">
                <div class="flex items-center gap-3">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-500 font-display text-lg font-bold text-white">365</div>
                    <div>
                        <p class="font-display text-lg font-bold text-white">Shop 365</p>
                        <p class="text-xs text-white/60">Smart Shopping, Smarter Management</p>
                    </div>
                </div>
            </div>
            <div class="relative z-10 p-10">
                <h2 class="max-w-md font-display text-3xl font-bold leading-tight text-white">
                    Everything your mart needs, in one calm workspace.
                </h2>
                <p class="mt-4 max-w-md text-sm leading-relaxed text-white/60">
                    Fast barcode billing, live stock ledgers, purchasing, cash shifts and profit reporting — built for real grocery operations.
                </p>
                <div class="mt-8 grid grid-cols-3 gap-3">
                    <div class="rounded-xl border border-white/10 bg-white/5 p-3">
                        <p class="text-lg font-bold text-white">POS</p>
                        <p class="mt-0.5 text-[11px] text-white/50">Barcode-first billing</p>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/5 p-3">
                        <p class="text-lg font-bold text-white">Stock</p>
                        <p class="mt-0.5 text-[11px] text-white/50">Auditable ledger</p>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-white/5 p-3">
                        <p class="text-lg font-bold text-white">Insight</p>
                        <p class="mt-0.5 text-[11px] text-white/50">Real profit data</p>
                    </div>
                </div>
            </div>
            <div class="relative z-10 border-t border-white/10 p-10 text-xs text-white/40">
                Asia/Karachi · PKR · Single-branch mart management
            </div>
        </div>

        <div class="flex w-full items-center justify-center bg-surface-muted px-4 py-10 sm:px-8 lg:w-1/2">
            <div class="w-full max-w-md">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-600 font-display text-sm font-bold text-white">365</div>
                    <div>
                        <p class="font-display text-base font-bold text-ink">Shop 365</p>
                        <p class="text-[11px] text-ink-muted">Smart Shopping, Smarter Management</p>
                    </div>
                </div>
                <div class="rounded-2xl border border-line bg-surface p-6 shadow-card sm:p-8">
                    <h1 class="font-display text-2xl font-bold text-ink">{{ title }}</h1>
                    <p v-if="subtitle" class="mt-1.5 text-sm text-ink-muted">{{ subtitle }}</p>
                    <div class="mt-6">
                        <slot />
                    </div>
                </div>
                <p class="mt-6 text-center text-xs text-ink-soft">© {{ new Date().getFullYear() }} Shop 365 · Secure staff access</p>
            </div>
        </div>
    </div>
</template>
