@extends('layouts.app')

@section('title', 'My Account')
@section('subtitle', 'Account details and password security')

@section('content')
<div class="grid gap-6 lg:grid-cols-2">
    <x-card title="Account Profile" subtitle="Your sign-in information">
        <dl class="space-y-4 text-sm">
            <div>
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Full Name</dt>
                <dd class="mt-1 font-semibold text-ink">{{ $user->name }}</dd>
            </div>
            <div>
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Email</dt>
                <dd class="mt-1 text-ink">{{ $user->email }}</dd>
            </div>
            <div>
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Contact Number</dt>
                <dd class="mt-1 text-ink">{{ $user->phone ?: 'Not set' }}</dd>
            </div>
        </dl>
    </x-card>

    <x-card title="Change Password" subtitle="Use a strong password of at least 8 characters">
        <form method="POST" action="{{ route('profile.password.update') }}" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="current_password" class="block text-xs font-semibold text-ink">Current Password</label>
                <input id="current_password" name="current_password" type="password" required class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
            </div>

            <div>
                <label for="password" class="block text-xs font-semibold text-ink">New Password</label>
                <input id="password" name="password" type="password" required class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
            </div>

            <div>
                <label for="password_confirmation" class="block text-xs font-semibold text-ink">Confirm New Password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
            </div>

            <button type="submit" class="rounded-xl bg-forest px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-forest-hover">
                Update Password
            </button>
        </form>
    </x-card>
</div>
@endsection
