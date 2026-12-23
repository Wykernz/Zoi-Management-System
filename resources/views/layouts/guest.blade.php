<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sign In') — {{ config('app.name', 'Zoi Pastry & Pasta') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-cream text-ink antialiased">
    <div class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden px-4 py-12">
        {{-- Soft pastel ambient orbs --}}
        <div class="pointer-events-none absolute -left-24 -top-24 h-80 w-80 rounded-full bg-sage-100/70 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 -right-24 h-80 w-80 rounded-full bg-gold-light blur-3xl"></div>

        <div class="relative w-full max-w-md zoi-page-enter">
            <div class="mb-7 text-center">
                <div class="mx-auto mb-3.5 flex h-12 w-12 items-center justify-center rounded-2xl bg-forest text-white shadow-md">
                    <span class="text-xl font-bold tracking-tight">Z</span>
                </div>
                <h1 class="text-2xl font-bold tracking-tight text-ink">Zoi Pastry &amp; Pasta</h1>
                <p class="mt-1 text-sm text-muted">Modern Bakery &amp; Order Management</p>
            </div>

            @yield('content')

            <p class="mt-6 text-center text-xs text-muted">
                &copy; {{ date('Y') }} Zoi Pastry &amp; Pasta &middot; Asia/Manila
            </p>
        </div>
    </div>
</body>
</html>
