@props([
    'title' => 'Confirm Action',
    'message' => 'Are you sure you want to continue?',
    'confirmLabel' => 'Confirm',
    'confirmClasses' => 'bg-rose-600 hover:bg-rose-700 text-white',
])

<div x-data="{ open: false }" class="inline-block">
    <span @click="open = true">
        {{ $trigger }}
    </span>

    <div
        x-show="open"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4"
        @keydown.escape.window="open = false"
    >
        <div @click.outside="open = false" class="w-full max-w-md rounded-xl border border-warm-border bg-white p-6 shadow-lg">
            <h3 class="text-base font-semibold text-gray-900">{{ $title }}</h3>
            <p class="mt-2 text-sm text-gray-600">{{ $message }}</p>

            <div class="mt-6 flex items-center justify-end gap-3">
                <button
                    type="button"
                    @click="open = false"
                    class="rounded-lg border border-warm-border bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream"
                >
                    Cancel
                </button>
                {{ $action }}
            </div>
        </div>
    </div>
</div>
