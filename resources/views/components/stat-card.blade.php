@props([
    'label',
    'value',
    'hint' => null,
    'accent' => 'forest',
])

@php
    $accentStyles = match ($accent) {
        'gold' => 'border-l-gold',
        'amber' => 'border-l-amber-500',
        'emerald' => 'border-l-emerald-600',
        'rose' => 'border-l-rose-500',
        default => 'border-l-forest',
    };
@endphp

<div class="rounded-xl border border-warm-border border-l-4 {{ $accentStyles }} bg-white p-5 shadow-xs">
    <p class="text-xs font-medium uppercase tracking-wider text-gray-500">{{ $label }}</p>
    <p class="mt-2 text-2xl font-semibold tracking-tight text-gray-900">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1 text-xs text-gray-500">{{ $hint }}</p>
    @endif
</div>
