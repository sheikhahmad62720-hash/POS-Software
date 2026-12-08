<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0f766e">

        <title inertia>{{ config('app.name', 'Shop 365') }}</title>

        <link rel="icon" type="image/svg+xml" href="/favicon.svg">

        @routes
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead

        <script>
            (function () {
                const theme = localStorage.getItem('shop365-theme');
                if (theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.classList.add('dark');
                }
            })();
        </script>
    </head>
    <body class="h-full font-sans antialiased bg-surface-muted text-ink">
        @inertia
    </body>
</html>
