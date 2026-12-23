@props([
    'title' => null,
    'subtitle' => null,
    'padding' => 'p-5 sm:p-6',
    'hover' => false,
])

@php
    $padClass = $padding === false ? 'p-0' : ($padding === true ? 'p-5 sm:p-6' : $padding);
    $headerContent = $actions ?? ($header ?? null);
@endphp

<div {{ $attributes->merge(['class' => 'zoi-card rounded-2xl '.($hover ? 'zoi-card-hover ' : '').$padClass]) }}>
    @if ($title || $headerContent)
        <div class="{{ $padClass === 'p-0' ? 'px-5 pt-5 pb-3 border-b border-border-warm/60' : 'mb-4' }} flex flex-wrap items-start justify-between gap-3">
            <div>
                @if ($title)
                    <h2 class="text-base font-semibold tracking-tight text-ink">{{ $title }}</h2>
                @endif
                @if ($subtitle)
                    <p class="mt-0.5 text-xs text-muted">{{ $subtitle }}</p>
                @endif
            </div>
            @if ($headerContent)
                <div class="flex items-center gap-2">{{ $headerContent }}</div>
            @endif
        </div>
    @endif

    {{ $slot }}
</div>
