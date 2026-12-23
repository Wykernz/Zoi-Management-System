<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 Access Restricted — {{ config('app.name', 'Zoi Management System') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-cream text-gray-800 antialiased flex items-center justify-center p-6">
    <div class="w-full max-w-md rounded-2xl border border-warm-border bg-white p-8 text-center shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-widest text-gold-dark">Error 403</p>
        <h1 class="mt-2 text-2xl font-semibold text-forest">Access Restricted</h1>
        <p class="mt-2 text-sm text-gray-600">
            You do not have the required permission to open this page. If you believe this is a mistake, please ask an Administrator to review your assigned role.
        </p>
        <div class="mt-6 flex justify-center gap-3">
            <a href="{{ url('/dashboard') }}" class="rounded-lg bg-forest px-5 py-2.5 text-sm font-semibold text-white hover:bg-forest-dark">
                Go to Dashboard
            </a>
        </div>
    </div>
</body>
</html>
