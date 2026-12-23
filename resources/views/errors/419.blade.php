<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>419 Session Expired — {{ config('app.name', 'Zoi Management System') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-cream text-gray-800 antialiased flex items-center justify-center p-6">
    <div class="w-full max-w-md rounded-2xl border border-warm-border bg-white p-8 text-center shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-widest text-gold-dark">Error 419</p>
        <h1 class="mt-2 text-2xl font-semibold text-forest">Session Expired</h1>
        <p class="mt-2 text-sm text-gray-600">
            Your form stayed open too long for security reasons. Please refresh the page or sign in again and resubmit.
        </p>
        <div class="mt-6 flex justify-center gap-3">
            <a href="{{ url('/login') }}" class="rounded-lg bg-forest px-5 py-2.5 text-sm font-semibold text-white hover:bg-forest-dark">
                Sign In Again
            </a>
        </div>
    </div>
</body>
</html>
