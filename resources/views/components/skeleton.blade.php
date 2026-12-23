@props([
    'variant' => 'line', // line | card | circle
    'class' => '',
])

@php
    $base = match($variant) {
        'circle' => 'rounded-full h-10 w-10',
        'card' => 'rounded-2xl h-28 w-full',
        default => 'rounded-lg h-4 w-full',
    };
@endphp

<div {{ $attributes->merge(['class' => "zoi-skeleton {$base} {$class}"]) }} aria-hidden="true"></div>
