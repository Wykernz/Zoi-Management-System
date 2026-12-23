<x-app-layout title="Staff & Roles" heading="Staff & Role Management">
    <x-slot:actions>
        <a
            href="{{ route('staff.create') }}"
            class="inline-flex items-center rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white transition hover:bg-forest-dark"
        >
            + Add Staff Member
        </a>
    </x-slot:actions>

    {{-- Search & Role Filter --}}
    <x-card class="mb-6">
        <form method="GET" action="{{ route('staff.index') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex-1">
                <label for="search" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Search Staff</label>
                <input
                    id="search"
                    name="search"
                    type="text"
                    value="{{ $search }}"
                    placeholder="Name, email, or phone number..."
                    class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                >
            </div>

            <div class="sm:w-56">
                <label for="role" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Filter by Role</label>
                <select
                    id="role"
                    name="role"
                    class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                >
                    <option value="">All Roles</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->slug }}" @selected($roleFilter === $role->slug)>{{ $role->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">
                    Filter
                </button>
                @if ($search !== '' || $roleFilter !== '')
                    <a href="{{ route('staff.index') }}" class="rounded-lg border border-warm-border px-3.5 py-2 text-sm text-gray-600 hover:bg-cream">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </x-card>

    {{-- Staff Table --}}
    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-warm-border text-sm">
                <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-5 py-3.5">Staff Member</th>
                        <th class="px-5 py-3.5">Roles</th>
                        <th class="px-5 py-3.5">Status</th>
                        <th class="px-5 py-3.5">Last Login</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-warm-border">
                    @forelse ($staffMembers as $member)
                        <tr class="hover:bg-cream/40">
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-gray-900">{{ $member->name }}</p>
                                <p class="text-xs text-gray-500">{{ $member->email }} {{ $member->phone ? "· {$member->phone}" : '' }}</p>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($member->roles as $role)
                                        <span class="rounded-full bg-forest-soft px-2.5 py-0.5 text-xs font-medium text-forest">
                                            {{ $role->name }}
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-5 py-3.5">
                                @if ($member->is_active)
                                    <x-status-badge label="Active" classes="bg-emerald-50 text-emerald-800 border border-emerald-200" />
                                @else
                                    <x-status-badge label="Deactivated" classes="bg-rose-50 text-rose-800 border border-rose-200" />
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-xs text-gray-500">
                                {{ $member->last_login_at ? $member->last_login_at->diffForHumans() : 'Never' }}
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <a
                                        href="{{ route('staff.edit', $member) }}"
                                        class="rounded-lg border border-warm-border px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-cream"
                                    >
                                        Edit
                                    </a>

                                    @can('toggleActive', $member)
                                        <x-confirm-modal
                                            :title="$member->is_active ? 'Deactivate Staff Account' : 'Reactivate Staff Account'"
                                            :message="$member->is_active
                                                ? 'Deactivating ' . $member->name . ' will immediately block their access while preserving all historical order and audit records.'
                                                : 'Reactivating ' . $member->name . ' will allow them to sign in again.'"
                                        >
                                            <x-slot:trigger>
                                                <button
                                                    type="button"
                                                    class="rounded-lg border px-3 py-1.5 text-xs font-medium {{ $member->is_active ? 'border-rose-200 text-rose-700 hover:bg-rose-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}"
                                                >
                                                    {{ $member->is_active ? 'Deactivate' : 'Activate' }}
                                                </button>
                                            </x-slot:trigger>
                                            <x-slot:action>
                                                <form method="POST" action="{{ route('staff.toggle-active', $member) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button
                                                        type="submit"
                                                        class="rounded-lg px-4 py-2 text-sm font-medium text-white {{ $member->is_active ? 'bg-rose-600 hover:bg-rose-700' : 'bg-forest hover:bg-forest-dark' }}"
                                                    >
                                                        {{ $member->is_active ? 'Yes, Deactivate' : 'Yes, Activate' }}
                                                    </button>
                                                </form>
                                            </x-slot:action>
                                        </x-confirm-modal>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-8 text-center text-sm text-gray-500">
                                No staff members matched your search.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($staffMembers->hasPages())
            <div class="border-t border-warm-border px-5 py-3">
                {{ $staffMembers->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
