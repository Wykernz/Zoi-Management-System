<x-app-layout title="Edit Staff Member" heading="Edit Staff Member">
    <div class="max-w-2xl">
        <x-card title="Update {{ $staff->name }}" subtitle="Leave the password fields blank to keep their current password.">
            <form method="POST" action="{{ route('staff.update', $staff) }}" class="space-y-5">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name" class="block text-sm font-medium text-gray-700">Full Name</label>
                        <input
                            id="name"
                            name="name"
                            type="text"
                            value="{{ old('name', $staff->name) }}"
                            required
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                        >
                    </div>

                    <div>
                        <label for="phone" class="block text-sm font-medium text-gray-700">Phone Number (optional)</label>
                        <input
                            id="phone"
                            name="phone"
                            type="text"
                            value="{{ old('phone', $staff->phone) }}"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                        >
                    </div>
                </div>

                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700">Email Address</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value="{{ old('email', $staff->email) }}"
                        required
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-700">New Password (optional)</label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                        >
                    </div>
                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-gray-700">Confirm New Password</label>
                        <input
                            id="password_confirmation"
                            name="password_confirmation"
                            type="password"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                        >
                    </div>
                </div>

                @php
                    $selectedRoleIds = old('roles', $staff->roles->pluck('id')->all());
                @endphp

                <div>
                    <p class="block text-sm font-medium text-gray-700">Assigned Roles</p>
                    <div class="mt-2.5 space-y-2">
                        @foreach ($roles as $role)
                            <label class="flex items-start gap-3 rounded-lg border border-warm-border p-3 hover:bg-cream/60">
                                <input
                                    type="checkbox"
                                    name="roles[]"
                                    value="{{ $role->id }}"
                                    @checked(in_array($role->id, $selectedRoleIds))
                                    class="mt-0.5 rounded border-warm-border text-forest focus:ring-forest"
                                >
                                <span class="text-sm">
                                    <span class="font-medium text-gray-900">{{ $role->name }}</span>
                                    <span class="block text-xs text-gray-500">{{ $role->description }} ({{ $role->permissions_count }} permissions)</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-warm-border pt-4">
                    <a href="{{ route('staff.index') }}" class="rounded-lg border border-warm-border px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream">
                        Cancel
                    </a>
                    <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-dark">
                        Save Changes
                    </button>
                </div>
            </form>
        </x-card>
    </div>
</x-app-layout>
