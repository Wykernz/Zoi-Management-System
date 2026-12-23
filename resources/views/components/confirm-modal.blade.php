@props([
    'title' => 'Confirm action',
    'message' => 'Are you sure you want to proceed?',
    'confirmText' => 'Confirm',
    'cancelText' => 'Cancel',
    'danger' => false,
    'action' => null,
    'method' => 'POST',
    'id' => null,
])

<div
    x-data="{ open: false }"
    @keydown.escape.window="open = false"
    @if($id) data-modal-id="{{ $id }}" @endif
    class="inline-block"
>
    <div @click="open = true">
        {{ $trigger }}
    </div>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-50 flex items-center justify-center bg-ink/40 p-4 backdrop-blur-[2px]"
        role="dialog"
        aria-modal="true"
    >
        <div
            @click.outside="open = false"
            x-show="open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="w-full max-w-md rounded-2xl border border-border-warm bg-white p-6 text-left shadow-xl"
        >
            <div class="flex items-start gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $danger ? 'bg-blush text-rose-600' : 'bg-sage-50 text-forest' }}">
                    @if ($danger)
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4m0 4h.01"/></svg>
                    @else
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg>
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-base font-semibold text-ink">{{ $title }}</h3>
                    <p class="mt-1 text-sm text-muted">{{ $message }}</p>
                </div>
            </div>

            @if (is_string($action) && $action !== '')
                <form method="POST" action="{{ $action }}" class="mt-5 space-y-4">
                    @csrf
                    @if (!in_array(strtoupper($method), ['GET', 'POST']))
                        @method($method)
                    @endif

                    {{ $slot }}

                    <div class="flex items-center justify-end gap-2.5 pt-2">
                        <button
                            type="button"
                            @click="open = false"
                            class="rounded-xl border border-border-warm bg-white px-4 py-2 text-sm font-medium text-ink transition hover:bg-cream-dark"
                        >
                            {{ $cancelText }}
                        </button>
                        <button
                            type="submit"
                            class="rounded-xl px-4 py-2 text-sm font-semibold text-white transition {{ $danger ? 'bg-rose-600 hover:bg-rose-700' : 'bg-forest hover:bg-forest-hover' }}"
                        >
                            {{ $confirmText }}
                        </button>
                    </div>
                </form>
            @else
                <div class="mt-5">
                    {{ $slot }}
                    <div class="mt-4 flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            @click="open = false"
                            class="rounded-xl border border-border-warm bg-white px-4 py-2 text-sm font-medium text-ink transition hover:bg-cream-dark"
                        >
                            {{ $cancelText }}
                        </button>
                        @if ($action instanceof \Illuminate\View\ComponentSlot)
                            {{ $action }}
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
