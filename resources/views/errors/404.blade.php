<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>404 Page Not Found — {{ config('app.name', 'Zoi Management System') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-cream text-gray-800 antialiased flex items-center justify-center p-6">
    <div class="w-full max-w-md rounded-2xl border border-warm-border bg-white p-8 text-center shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-widest text-gold-dark">Error 404</p>
        <h1 class="mt-2 text-2xl font-semibold text-forest">Page Not Found</h1>
        <p class="mt-2 text-sm text-gray-600">
            The page or record you are looking for could not be found or may have been archived.
        </p>
        <div class="mt-6 flex justify-center gap-3">
            <a href="{{ url('/dashboard') }}" class="rounded-lg bg-forest px-5 py-2.5 text-sm font-semibold text-white hover:bg-forest-dark">
                Back to Dashboard
            </a>
        </div>
    </div>
</body>
</html>
