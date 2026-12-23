@props(['type' => 'success', 'message' => null])

@php
    $styles = match($type) {
        'error', 'danger' => 'bg-rose-50/90 border-rose-200 text-rose-800',
        'warning' => 'bg-amber-50/90 border-amber-200 text-amber-800',
        'info' => 'bg-sky-50/90 border-sky-200 text-sky-800',
        default => 'bg-sage-50/90 border-sage-200 text-forest',
    };
@endphp

@if ($message || $slot->isNotEmpty())
    <div {{ $attributes->merge(['class' => "mb-4 flex items-start justify-between gap-3 rounded-2xl border px-4 py-3 text-sm {$styles} zoi-page-enter"]) }} role="alert">
        <div class="flex items-start gap-2.5">
            @if ($type === 'error' || $type === 'danger')
                <svg class="mt-0.5 h-4 w-4 shrink-0 text-rose-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4m0 4h.01"/></svg>
            @elseif ($type === 'warning')
                <svg class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4m0 4h.01"/></svg>
            @else
                <svg class="mt-0.5 h-4 w-4 shrink-0 text-forest" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg>
            @endif
            <div class="font-medium">{{ $message ?? $slot }}</div>
        </div>
    </div>
@endif
