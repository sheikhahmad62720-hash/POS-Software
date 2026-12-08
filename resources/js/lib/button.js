const variants = {
    primary: 'bg-brand-600 text-white hover:bg-brand-700 shadow-sm',
    secondary: 'bg-surface-muted text-ink hover:bg-line/70 border border-line',
    outline: 'bg-transparent text-ink border border-line hover:bg-surface-muted',
    ghost: 'bg-transparent text-ink-muted hover:bg-surface-muted hover:text-ink',
    danger: 'bg-rose-600 text-white hover:bg-rose-700 shadow-sm',
    'danger-soft': 'bg-rose-50 text-rose-700 hover:bg-rose-100 dark:bg-rose-500/10 dark:text-rose-300 dark:hover:bg-rose-500/20',
    success: 'bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm',
    warning: 'bg-amber-500 text-white hover:bg-amber-600 shadow-sm',
    dark: 'bg-slate-900 text-white hover:bg-slate-800 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-200',
};

const sizes = {
    xs: 'h-8 px-2.5 text-xs',
    sm: 'h-9 px-3 text-sm',
    md: 'h-10 px-4 text-sm',
    lg: 'h-11 px-5 text-sm',
    xl: 'h-12 px-6 text-base',
};

export { variants as buttonVariants, sizes as buttonSizes };
