<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? View::getSection('title', 'Dashboard') }} — {{ config('app.name', 'Zoi Pastry & Pasta') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-cream text-ink antialiased">
@php
    $navGroups = [
        [
            'label' => 'Overview',
            'items' => [
                [
                    'label' => 'Dashboard',
                    'route' => 'dashboard',
                    'pattern' => 'dashboard',
                    'icon' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/>',
                ],
            ],
        ],
        [
            'label' => 'Operations',
            'items' => [
                [
                    'label' => 'Orders',
                    'route' => 'orders.index',
                    'pattern' => 'orders.*',
                    'icon' => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>',
                ],
                [
                    'label' => 'Customers',
                    'route' => 'customers.index',
                    'pattern' => 'customers.*',
                    'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
                ],
                [
                    'label' => 'Payments',
                    'route' => 'payments.index',
                    'pattern' => 'payments.*',
                    'icon' => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>',
                ],
            ],
        ],
        [
            'label' => 'Menu',
            'items' => [
                [
                    'label' => 'Products',
                    'route' => 'products.index',
                    'pattern' => 'products.*',
                    'icon' => '<path d="M12 2a4 4 0 0 0-4 4c0 1.4.7 2.6 1.8 3.3L6 22h12l-3.8-12.7A4 4 0 0 0 16 6a4 4 0 0 0-4-4Z"/><path d="M6 16h12"/>',
                ],
                [
                    'label' => 'Categories',
                    'route' => 'categories.index',
                    'pattern' => 'categories.*',
                    'icon' => '<path d="M4 9h16M4 15h16M10 3 8 21M16 3l-2 18"/>',
                ],
            ],
        ],
        [
            'label' => 'Insights',
            'items' => [
                [
                    'label' => 'Reports',
                    'route' => 'reports.index',
                    'pattern' => 'reports.*',
                    'icon' => '<path d="M3 3v18h18"/><path d="M7 16v-4"/><path d="M12 16V8"/><path d="M17 16v-6"/>',
                ],
                [
                    'label' => 'Settings',
                    'route' => 'settings.edit',
                    'pattern' => 'settings.*',
                    'icon' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
                ],
            ],
        ],
    ];

    $initialToasts = [];
    if (session('success')) {
        $initialToasts[] = ['type' => 'success', 'message' => session('success')];
    }
    if (session('error')) {
        $initialToasts[] = ['type' => 'error', 'message' => session('error')];
    }
    $userInitials = collect(explode(' ', auth()->user()->name ?? 'Z'))
        ->filter()
        ->take(2)
        ->map(fn ($w) => strtoupper(substr($w, 0, 1)))
        ->implode('');
@endphp

<div
    x-data="{
        sidebarOpen: false,
        collapsed: localStorage.getItem('zoi_sidebar_collapsed') === '1',
        toggleCollapse() {
            this.collapsed = !this.collapsed;
            localStorage.setItem('zoi_sidebar_collapsed', this.collapsed ? '1' : '0');
        }
    }"
    class="min-h-screen flex bg-cream"
>
    {{-- Mobile Backdrop --}}
    <div
        x-show="sidebarOpen"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click="sidebarOpen = false"
        class="fixed inset-0 z-40 bg-ink/35 backdrop-blur-[2px] lg:hidden"
    ></div>

    {{-- Desktop & Mobile Sidebar --}}
    <aside
        :class="[
            sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
            collapsed ? 'lg:w-[78px]' : 'lg:w-64'
        ]"
        class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-border-warm bg-white transition-all duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] lg:sticky lg:top-0 lg:h-screen"
    >
        {{-- Brand Header --}}
        <div class="flex h-16 items-center justify-between border-b border-border-warm/80 px-4">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-3 overflow-hidden">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-forest text-white shadow-sm">
                    <span class="text-sm font-bold tracking-tight">Z</span>
                </div>
                <div x-show="!collapsed" x-transition.opacity.duration.150ms class="min-w-0 leading-tight">
                    <p class="truncate text-sm font-bold tracking-tight text-ink">Zoi</p>
                    <p class="truncate text-[10px] font-medium uppercase tracking-[0.12em] text-gold">Pastry &amp; Pasta</p>
                </div>
            </a>

            <button
                type="button"
                @click="sidebarOpen = false"
                class="rounded-lg p-1.5 text-muted hover:bg-cream-dark hover:text-ink lg:hidden"
                aria-label="Close sidebar"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>

        {{-- Navigation Groups --}}
        <nav class="zoi-scroll flex-1 overflow-y-auto px-3 py-4 space-y-5" aria-label="Main navigation">
            @foreach ($navGroups as $group)
                <div>
                    <p
                        x-show="!collapsed"
                        x-transition.opacity.duration.150ms
                        class="mb-2 px-3 text-[10px] font-semibold uppercase tracking-[0.12em] text-muted/80"
                    >
                        {{ $group['label'] }}
                    </p>
                    <ul class="space-y-1">
                        @foreach ($group['items'] as $item)
                            @php
                                $active = request()->routeIs($item['pattern']);
                            @endphp
                            <li>
                                <a
                                    href="{{ route($item['route']) }}"
                                    title="{{ $item['label'] }}"
                                    class="group relative flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-all duration-200 {{ $active ? 'bg-sage-50 text-forest shadow-[inset_0_0_0_1px_#C5DCD0]' : 'text-muted hover:bg-cream-dark/70 hover:text-ink' }}"
                                >
                                    @if ($active)
                                        <span class="absolute left-0 top-1/2 h-5 w-1 -translate-y-1/2 rounded-r-full bg-forest"></span>
                                    @endif
                                    <svg
                                        class="h-[18px] w-[18px] shrink-0 transition-transform duration-200 group-hover:scale-105 {{ $active ? 'text-forest' : 'text-muted group-hover:text-ink' }}"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.8"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >{!! $item['icon'] !!}</svg>
                                    <span x-show="!collapsed" x-transition.opacity.duration.150ms class="truncate">
                                        {{ $item['label'] }}
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </nav>

        {{-- Collapse Toggle (Desktop) --}}
        <div class="hidden border-t border-border-warm/80 p-3 lg:block">
            <button
                type="button"
                @click="toggleCollapse()"
                class="flex w-full items-center justify-center gap-2 rounded-xl border border-border-warm bg-cream/60 px-3 py-2 text-xs font-medium text-muted transition hover:bg-cream-dark hover:text-ink"
                :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
            >
                <svg
                    class="h-4 w-4 transition-transform duration-300"
                    :class="collapsed ? 'rotate-180' : ''"
                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                ><path d="m15 18-6-6 6-6"/></svg>
                <span x-show="!collapsed" x-transition.opacity.duration.150ms>Collapse</span>
            </button>
        </div>
    </aside>

    {{-- Main Workspace --}}
    <div class="flex min-w-0 flex-1 flex-col">
        {{-- Sticky Top Header --}}
        <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-border-warm/80 bg-white/90 px-4 backdrop-blur-md sm:px-6 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
                <button
                    type="button"
                    @click="sidebarOpen = true"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-border-warm bg-white text-ink transition hover:bg-cream-dark lg:hidden"
                    aria-label="Open menu"
                >
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <div class="min-w-0">
                    <h1 class="truncate text-base font-bold tracking-tight text-ink sm:text-lg">{{ $heading ?? $title ?? View::getSection('title', 'Dashboard') }}</h1>
                    @hasSection('subtitle')
                        <p class="hidden truncate text-xs text-muted sm:block">@yield('subtitle')</p>
                    @endif
                </div>
            </div>

            <div class="flex items-center gap-2.5 sm:gap-3">
                {{-- Quick Order Search --}}
                <form action="{{ route('orders.index') }}" method="GET" class="relative hidden md:block">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <input
                        type="search"
                        name="search"
                        value="{{ request()->routeIs('orders.index') ? request('search') : '' }}"
                        placeholder="Search orders..."
                        class="h-9 w-52 rounded-xl border border-border-warm bg-cream/70 pl-9 pr-3 text-xs text-ink placeholder:text-muted/80 transition focus:w-64 focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10"
                    >
                </form>

                {{-- Primary CTA --}}
                <a
                    href="{{ route('orders.create') }}"
                    class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-forest px-3.5 text-xs font-semibold text-white shadow-sm transition hover:bg-forest-hover active:scale-[0.98]"
                >
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14"/></svg>
                    <span class="hidden sm:inline">New Order</span>
                </a>

                {{-- Account Dropdown --}}
                <div x-data="{ open: false }" class="relative">
                    <button
                        type="button"
                        @click="open = !open"
                        class="flex items-center gap-2 rounded-xl border border-border-warm bg-white py-1 pl-1 pr-2.5 text-left transition hover:bg-cream-dark/60"
                    >
                        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-gold-light text-[11px] font-bold text-gold">
                            {{ $userInitials ?: 'Z' }}
                        </span>
                        <span class="hidden max-w-[110px] truncate text-xs font-semibold text-ink sm:block">
                            {{ auth()->user()->name }}
                        </span>
                        <svg class="h-3.5 w-3.5 text-muted transition-transform duration-200" :class="open ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
                    </button>

                    <div
                        x-show="open"
                        x-cloak
                        @click.outside="open = false"
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-95 -translate-y-1"
                        class="absolute right-0 mt-2 w-56 origin-top-right rounded-2xl border border-border-warm bg-white p-1.5 shadow-xl"
                    >
                        <div class="border-b border-border-warm/70 px-3 py-2.5">
                            <p class="truncate text-xs font-semibold text-ink">{{ auth()->user()->name }}</p>
                            <p class="truncate text-[11px] text-muted">{{ auth()->user()->email }}</p>
                        </div>
                        <div class="py-1">
                            <a href="{{ route('profile.edit') }}" class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-ink transition hover:bg-cream-dark">
                                <svg class="h-4 w-4 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path d="M4 20a8 8 0 0 1 16 0"/></svg>
                                Profile &amp; Password
                            </a>
                            <a href="{{ route('settings.audit-logs') }}" class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-ink transition hover:bg-cream-dark">
                                <svg class="h-4 w-4 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="9"/></svg>
                                Activity Logs
                            </a>
                        </div>
                        <div class="border-t border-border-warm/70 pt-1">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-rose-600 transition hover:bg-rose-50">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                                    Sign out
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        {{-- Page Body --}}
        <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8 zoi-page-enter">
            <div class="mx-auto w-full max-w-[1400px]">
                @if (session('success'))
                    <x-alert type="success" :message="session('success')" />
                @endif
                @if (session('error'))
                    <x-alert type="error" :message="session('error')" />
                @endif
                @if (isset($errors) && $errors->any())
                    <x-alert type="error" :message="$errors->first()" />
                @endif

                @isset($actions)
                    <div class="mb-5 flex flex-wrap items-center justify-end gap-2">
                        {{ $actions }}
                    </div>
                @endisset

                @isset($slot)
                    {{ $slot }}
                @else
                    @yield('content')
                @endisset
            </div>
        </main>
    </div>
</div>

{{-- Floating Toast Notifications --}}
<div
    x-data="toastManager(@js($initialToasts))"
    aria-live="polite"
    class="pointer-events-none fixed bottom-5 right-5 z-[60] flex w-full max-w-sm flex-col gap-2.5 px-4 sm:px-0"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div
            x-transition:enter="transition ease-out duration-250"
            x-transition:enter-start="opacity-0 translate-y-3 scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-180"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 translate-y-2 scale-95"
            class="pointer-events-auto flex items-start gap-3 rounded-2xl border bg-white px-4 py-3 shadow-lg"
            :class="toast.type === 'error' ? 'border-rose-200 text-rose-800' : 'border-sage-200 text-forest'"
        >
            <div
                class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full"
                :class="toast.type === 'error' ? 'bg-rose-100 text-rose-600' : 'bg-sage-100 text-forest'"
            >
                <svg x-show="toast.type !== 'error'" class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="m5 12 5 5L20 7"/></svg>
                <svg x-show="toast.type === 'error'" class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </div>
            <p class="flex-1 text-xs font-medium leading-relaxed text-ink" x-text="toast.message"></p>
            <button
                type="button"
                @click="dismiss(toast.id)"
                class="text-muted transition hover:text-ink"
                aria-label="Dismiss notification"
            >
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>
    </template>
</div>

@stack('scripts')
</body>
</html>
