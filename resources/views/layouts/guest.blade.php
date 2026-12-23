<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? "{$title} — " : '' }}{{ config('app.name', 'Zoi Management System') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-cream text-gray-800 antialiased">
    <div class="flex min-h-screen flex-col items-center justify-center px-4 py-12">
        <div class="mb-6 text-center">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-forest text-xl font-semibold text-white shadow-xs">
                Z
            </div>
            <h1 class="mt-3 text-xl font-semibold tracking-tight text-forest">
                {{ config('app.name', 'Zoi Management System') }}
            </h1>
            <p class="mt-1 text-xs font-medium uppercase tracking-widest text-gold-dark">
                Pastry &amp; Pasta Operations
            </p>
        </div>

        <div class="w-full max-w-md rounded-2xl border border-warm-border bg-white p-8 shadow-sm">
            {{ $slot }}
        </div>
    </div>
</body>
</html>
