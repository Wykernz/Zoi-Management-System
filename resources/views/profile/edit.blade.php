<x-app-layout title="My Account" heading="My Account & Security">
    <div class="grid gap-6 lg:grid-cols-2">
        <x-card title="Staff Profile" subtitle="Your account details and assigned roles">
            <dl class="space-y-4 text-sm">
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Full Name</dt>
                    <dd class="mt-1 font-medium text-gray-900">{{ $user->name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Email</dt>
                    <dd class="mt-1 text-gray-800">{{ $user->email }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Contact Number</dt>
                    <dd class="mt-1 text-gray-800">{{ $user->phone ?: 'Not set' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Assigned Roles</dt>
                    <dd class="mt-1.5 flex flex-wrap gap-2">
                        @forelse ($user->roles as $role)
                            <span class="rounded-full bg-forest-soft px-3 py-1 text-xs font-medium text-forest">
                                {{ $role->name }}
                            </span>
                        @empty
                            <span class="text-gray-500">No roles assigned</span>
                        @endforelse
                    </dd>
                </div>
            </dl>
        </x-card>

        <x-card title="Change Password" subtitle="Use a strong password of at least 8 characters">
            <form method="POST" action="{{ route('profile.password.update') }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label for="current_password" class="block text-sm font-medium text-gray-700">Current Password</label>
                    <input
                        id="current_password"
                        name="current_password"
                        type="password"
                        required
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700">New Password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >
                </div>

                <div>
                    <label for="password_confirmation" class="block text-sm font-medium text-gray-700">Confirm New Password</label>
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        required
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >
                </div>

                <button
                    type="submit"
                    class="rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white transition hover:bg-forest-dark"
                >
                    Update Password
                </button>
            </form>
        </x-card>
    </div>
</x-app-layout>
