@props([
    'enum' => null,
    'label' => null,
    'classes' => 'bg-gray-100 text-gray-700 border border-gray-200',
])

@php
    $displayLabel = $enum ? $enum->label() : ($label ?? '');
    $badgeClasses = ($enum && method_exists($enum, 'badgeClasses')) ? $enum->badgeClasses() : $classes;
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {$badgeClasses}"]) }}>
    {{ $displayLabel }}
</span>
