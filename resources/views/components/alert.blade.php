@if (session('success'))
    <div x-data="{ open: true }" x-show="open" class="mb-5 flex items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
        <span>{{ session('success') }}</span>
        <button type="button" @click="open = false" class="text-emerald-700 hover:text-emerald-900" aria-label="Dismiss">&times;</button>
    </div>
@endif

@if (session('status'))
    <div x-data="{ open: true }" x-show="open" class="mb-5 flex items-center justify-between gap-3 rounded-xl border border-warm-border bg-forest-soft px-4 py-3 text-sm text-forest">
        <span>{{ session('status') }}</span>
        <button type="button" @click="open = false" class="text-forest hover:text-forest-dark" aria-label="Dismiss">&times;</button>
    </div>
@endif

@if (session('error'))
    <div x-data="{ open: true }" x-show="open" class="mb-5 flex items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
        <span>{{ session('error') }}</span>
        <button type="button" @click="open = false" class="text-rose-700 hover:text-rose-900" aria-label="Dismiss">&times;</button>
    </div>
@endif

@if ($errors->any())
    <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
        <p class="font-semibold">Please fix the following errors:</p>
        <ul class="mt-1 list-disc space-y-0.5 pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
