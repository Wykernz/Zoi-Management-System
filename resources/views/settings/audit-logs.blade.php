<x-app-layout title="Audit Logs" heading="System Activity & Audit Logs">
    <x-slot:actions>
        <a href="{{ route('settings.edit') }}" class="rounded-lg border border-warm-border bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream">
            ← Back to Settings
        </a>
    </x-slot:actions>

    <x-card class="mb-6">
        <form method="GET" action="{{ route('settings.audit-logs') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Search</label>
                <input name="search" type="text" value="{{ $filters['search'] }}" placeholder="Action or description..." class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Staff Member</label>
                <select name="user_id" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                    <option value="">All Staff</option>
                    @foreach ($staff as $member)
                        <option value="{{ $member->id }}" @selected($filters['user_id'] === (string) $member->id)>{{ $member->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">From</label>
                <input name="date_from" type="date" value="{{ $filters['date_from'] }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">To</label>
                <input name="date_to" type="date" value="{{ $filters['date_to'] }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm">
            </div>
            <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-5">
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">Filter</button>
                <a href="{{ route('settings.audit-logs') }}" class="rounded-lg border border-warm-border px-3.5 py-2 text-sm text-gray-600 hover:bg-cream">Reset</a>
            </div>
        </form>
    </x-card>

    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-warm-border text-sm">
                <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-5 py-3.5">Timestamp</th>
                        <th class="px-5 py-3.5">Staff Actor</th>
                        <th class="px-5 py-3.5">Action</th>
                        <th class="px-5 py-3.5">Description</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-warm-border">
                    @forelse ($logs as $log)
                        <tr class="hover:bg-cream/40" x-data="{ showMeta: false }">
                            <td class="whitespace-nowrap px-5 py-3 text-xs text-gray-600">
                                {{ $log->created_at->format('M d, Y H:i:s') }}
                            </td>
                            <td class="px-5 py-3 text-xs font-medium text-gray-900">
                                {{ $log->user?->name ?? 'System' }}
                            </td>
                            <td class="px-5 py-3">
                                <span class="rounded-full bg-forest-soft px-2.5 py-0.5 font-mono text-[11px] font-medium text-forest">
                                    {{ $log->action }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-xs text-gray-700">
                                <p>{{ $log->description }}</p>
                                @if ($log->old_values || $log->new_values)
                                    <button type="button" @click="showMeta = !showMeta" class="mt-1 text-[11px] font-medium text-gold-dark hover:underline">
                                        <span x-text="showMeta ? 'Hide details' : 'Show details'"></span>
                                    </button>
                                    <div x-show="showMeta" x-cloak class="mt-2 grid gap-2 rounded-lg bg-cream p-2 font-mono text-[10px] sm:grid-cols-2">
                                        @if ($log->old_values)
                                            <div>
                                                <p class="font-sans font-semibold text-gray-500">Before</p>
                                                <pre class="whitespace-pre-wrap break-all">{{ json_encode($log->old_values, JSON_PRETTY_PRINT) }}</pre>
                                            </div>
                                        @endif
                                        @if ($log->new_values)
                                            <div>
                                                <p class="font-sans font-semibold text-gray-500">After</p>
                                                <pre class="whitespace-pre-wrap break-all">{{ json_encode($log->new_values, JSON_PRETTY_PRINT) }}</pre>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-8 text-center text-sm text-gray-500">
                                No audit log entries found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logs->hasPages())
            <div class="border-t border-warm-border px-5 py-3">
                {{ $logs->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
