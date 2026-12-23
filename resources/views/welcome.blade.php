<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Zoi Management System') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-cream text-gray-800 antialiased">
    <div class="mx-auto flex min-h-screen max-w-3xl flex-col justify-center px-6 py-12">
        <div class="rounded-2xl border border-warm-border bg-white p-8 shadow-sm sm:p-10">
            <div class="mb-6 flex items-center justify-between gap-4 border-b border-warm-border pb-6">
                <div>
                    <span class="inline-flex items-center rounded-full bg-gold-soft px-3 py-1 text-xs font-semibold tracking-wide text-gold-dark">
                        PHASE 2 SETUP COMPLETE
                    </span>
                    <h1 class="mt-3 text-2xl font-semibold tracking-tight text-forest sm:text-3xl">
                        {{ config('app.name') }}
                    </h1>
                    <p class="mt-1 text-sm text-gray-500">
                        Pastry &amp; Pasta Business Management Platform
                    </p>
                </div>
                <div class="hidden h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-forest text-lg font-semibold text-white sm:flex">
                    Z
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="rounded-xl border border-warm-border bg-cream/60 p-4">
                    <p class="text-xs font-medium uppercase tracking-wider text-gray-500">Framework</p>
                    <p class="mt-1 text-sm font-semibold text-gray-900">Laravel {{ app()->version() }} (PHP {{ PHP_VERSION }})</p>
                </div>
                <div class="rounded-xl border border-warm-border bg-cream/60 p-4">
                    <p class="text-xs font-medium uppercase tracking-wider text-gray-500">Frontend Stack</p>
                    <p class="mt-1 text-sm font-semibold text-gray-900">Blade + Tailwind CSS v4 + Alpine.js + Vite</p>
                </div>
                <div class="rounded-xl border border-warm-border bg-cream/60 p-4">
                    <p class="text-xs font-medium uppercase tracking-wider text-gray-500">Database Target</p>
                    <p class="mt-1 text-sm font-semibold text-gray-900">MySQL ({{ config('database.connections.mysql.database') }})</p>
                </div>
                <div class="rounded-xl border border-warm-border bg-cream/60 p-4">
                    <p class="text-xs font-medium uppercase tracking-wider text-gray-500">Timezone</p>
                    <p class="mt-1 text-sm font-semibold text-gray-900">{{ config('app.timezone') }}</p>
                </div>
            </div>

            {{-- Small Alpine.js interactivity check --}}
            <div x-data="{ showChecklist: false }" class="mt-6 border-t border-warm-border pt-6">
                <button
                    type="button"
                    @click="showChecklist = !showChecklist"
                    class="inline-flex items-center gap-2 rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white transition hover:bg-forest-dark focus:outline-none focus:ring-2 focus:ring-forest/40"
                >
                    <span x-text="showChecklist ? 'Hide Phase 2 Checklist' : 'Test Alpine.js (Show Checklist)'"></span>
                </button>

                <div x-show="showChecklist" x-transition class="mt-4 rounded-xl border border-warm-border bg-forest-soft/60 p-4 text-sm text-gray-700">
                    <p class="font-semibold text-forest">Alpine.js is working properly!</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-gray-600">
                        <li>Tailwind CSS custom palette loaded (warm cream, forest green, subtle gold)</li>
                        <li>Vite asset pipeline compiling CSS &amp; JS cleanly</li>
                        <li>Ready for Phase 3: MySQL Migrations, Eloquent Models &amp; Seeders</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
