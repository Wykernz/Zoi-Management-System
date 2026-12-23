@props([
    'label' => null,
    'classes' => 'bg-cream-dark text-muted',
    'status' => null,
    'dot' => true,
])

@php
    if ($status instanceof \BackedEnum) {
        $label = $label ?? (method_exists($status, 'label') ? $status->label() : ucfirst(str_replace('_', ' ', (string) $status->value)));
        $classes = method_exists($status, 'badgeClasses') ? $status->badgeClasses() : $classes;
    } elseif ($label === null && is_string($status)) {
        $label = ucfirst(str_replace('_', ' ', $status));
    }
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-semibold transition-colors duration-200 {$classes}"]) }}>
    @if ($dot)
        <span class="h-1.5 w-1.5 rounded-full bg-current opacity-70"></span>
    @endif
    {{ $label }}
</span>
