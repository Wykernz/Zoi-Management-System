@props([
    'label',
    'value',
    'subtext' => null,
    'href' => null,
    'tone' => 'sage', // sage | gold | blush | sky
    'rawNumber' => null,
    'prefix' => '',
    'suffix' => '',
    'decimals' => 0,
    'delayClass' => '',
])

@php
    $iconBg = match($tone) {
        'gold' => 'bg-gold-light text-gold',
        'blush' => 'bg-blush text-rose-600',
        'sky' => 'bg-sky-soft text-sky-700',
        default => 'bg-sage-50 text-forest',
    };
    $accentBorder = match($tone) {
        'gold' => 'hover:border-amber-200',
        'blush' => 'hover:border-rose-200',
        'sky' => 'hover:border-sky-200',
        default => 'hover:border-sage-200',
    };
@endphp

@if ($href)
    <a href="{{ $href }}" class="group zoi-card zoi-card-hover block rounded-2xl p-5 {{ $accentBorder }} {{ $delayClass }}">
@else
    <div class="zoi-card zoi-card-hover rounded-2xl p-5 {{ $accentBorder }} {{ $delayClass }}">
@endif
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ $label }}</p>
            @if ($rawNumber !== null)
                <p
                    class="mt-2 truncate text-2xl font-bold tracking-tight text-ink sm:text-[26px]"
                    x-data="countUp({{ (float) $rawNumber }}, @js($prefix), @js($suffix), {{ (int) $decimals }})"
                    x-text="display"
                >{{ $value }}</p>
            @else
                <p class="mt-2 truncate text-2xl font-bold tracking-tight text-ink sm:text-[26px]">{{ $value }}</p>
            @endif
        </div>
        @isset($icon)
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $iconBg }} transition-transform duration-200 group-hover:scale-105">
                {{ $icon }}
            </div>
        @endisset
    </div>
    @if ($subtext)
        <p class="mt-2.5 flex items-center gap-1.5 text-xs text-muted">
            {{ $subtext }}
        </p>
    @endif
@if ($href)
    </a>
@else
    </div>
@endif
