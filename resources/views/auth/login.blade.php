@extends('layouts.guest')

@section('title', 'Sign In')

@section('content')
<div class="zoi-card rounded-3xl p-7 sm:p-8">
    <div class="mb-6">
        <h2 class="text-lg font-bold tracking-tight text-ink">Welcome back</h2>
        <p class="mt-1 text-xs text-muted">Sign in to manage orders, menu items, customers, and payments.</p>
    </div>

    @if ($errors->any())
        <x-alert type="error" :message="$errors->first()" />
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="mb-1.5 block text-xs font-semibold text-ink">Email Address</label>
            <input
                id="email"
                type="email"
                name="email"
                value="{{ old('email') }}"
                required
                autofocus
                autocomplete="email"
                placeholder="you@example.com"
                class="w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted/70 transition focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10"
            >
        </div>

        <div>
            <label for="password" class="mb-1.5 block text-xs font-semibold text-ink">Password</label>
            <input
                id="password"
                type="password"
                name="password"
                required
                autocomplete="current-password"
                placeholder="Enter your password"
                class="w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted/70 transition focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10"
            >
        </div>

        <label class="flex cursor-pointer items-center gap-2.5 pt-1 text-xs text-muted">
            <input type="checkbox" name="remember" class="h-4 w-4 rounded border-border-warm text-forest focus:ring-forest/20">
            <span>Keep me signed in on this device</span>
        </label>

        <button
            type="submit"
            class="mt-2 inline-flex w-full items-center justify-center rounded-xl bg-forest px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-forest-hover active:scale-[0.99]"
        >
            Sign In
        </button>
    </form>
</div>
@endsection
