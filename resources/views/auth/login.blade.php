<x-guest-layout title="Staff Sign In">
    <h2 class="text-lg font-semibold text-gray-900">Sign in to your account</h2>
    <p class="mt-1 text-sm text-gray-500">Enter your staff credentials to access Zoi operations.</p>

    <div class="mt-5">
        <x-alert />
    </div>

    <form method="POST" action="{{ route('login.store') }}" class="mt-4 space-y-4">
        @csrf

        <div>
            <label for="email" class="block text-sm font-medium text-gray-700">Email address</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email') }}"
                required
                autofocus
                autocomplete="username"
                placeholder="staff@zoi.test"
                class="mt-1.5 block w-full rounded-lg border border-warm-border bg-white px-3.5 py-2.5 text-sm text-gray-900 placeholder-gray-400 focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
            >
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-gray-700">Password</label>
            <input
                id="password"
                name="password"
                type="password"
                required
                autocomplete="current-password"
                class="mt-1.5 block w-full rounded-lg border border-warm-border bg-white px-3.5 py-2.5 text-sm text-gray-900 focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
            >
        </div>

        <div class="flex items-center justify-between">
            <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                <input
                    type="checkbox"
                    name="remember"
                    value="1"
                    class="rounded border-warm-border text-forest focus:ring-forest"
                >
                <span>Remember me</span>
            </label>
        </div>

        <button
            type="submit"
            class="w-full rounded-lg bg-forest px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-forest-dark focus:outline-none focus:ring-2 focus:ring-forest/40"
        >
            Sign in
        </button>
    </form>
</x-guest-layout>
