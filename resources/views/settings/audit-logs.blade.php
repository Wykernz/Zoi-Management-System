@extends('layouts.app')

@section('title', 'Activity Logs')
@section('subtitle', 'Timestamped audit trail of order, payment, checklist, and catalog actions')

@section('content')
<div class="space-y-5">
    <div class="flex justify-end">
        <a href="{{ route('settings.edit') }}" class="rounded-xl border border-border-warm bg-white px-4 py-2 text-xs font-semibold text-ink hover:bg-cream-dark">
            &larr; Back to Settings
        </a>
    </div>

    <x-card padding="p-4">
        <form method="GET" action="{{ route('settings.audit-logs') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-muted">Search</label>
                <input name="search" type="text" value="{{ $filters['search'] }}" placeholder="Action or description..." class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-muted">From</label>
                <input name="date_from" type="date" value="{{ $filters['date_from'] }}" class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-muted">To</label>
                <input name="date_to" type="date" value="{{ $filters['date_to'] }}" class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 rounded-xl bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-hover">Filter</button>
                <a href="{{ route('settings.audit-logs') }}" class="rounded-xl border border-border-warm px-3 py-2 text-sm text-muted hover:bg-cream-dark">Reset</a>
            </div>
        </form>
    </x-card>

    <x-card :padding="false" class="overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border-warm/80 text-sm">
                <thead class="bg-cream/60 text-left text-[11px] font-semibold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3.5">Timestamp</th>
                        <th class="px-5 py-3.5">Actor</th>
                        <th class="px-5 py-3.5">Action</th>
                        <th class="px-5 py-3.5">Description</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-warm/60 bg-white">
                    @forelse ($logs as $log)
                        <tr class="hover:bg-cream/40" x-data="{ showMeta: false }">
                            <td class="whitespace-nowrap px-5 py-3 text-xs text-muted">
                                {{ $log->created_at->format('M d, Y H:i:s') }}
                            </td>
                            <td class="px-5 py-3 text-xs font-semibold text-ink">
                                {{ $log->user?->name ?? 'System' }}
                            </td>
                            <td class="px-5 py-3">
                                <span class="rounded-full bg-sage-50 px-2.5 py-0.5 font-mono text-[11px] font-medium text-forest">
                                    {{ $log->action }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-xs text-ink">
                                <p>{{ $log->description }}</p>
                                @if ($log->old_values || $log->new_values)
                                    <button type="button" @click="showMeta = !showMeta" class="mt-1 text-[11px] font-semibold text-gold hover:underline">
                                        <span x-text="showMeta ? 'Hide details' : 'Show details'"></span>
                                    </button>
                                    <div x-show="showMeta" x-cloak class="mt-2 grid gap-2 rounded-xl bg-cream p-2.5 font-mono text-[10px] sm:grid-cols-2">
                                        @if ($log->old_values)
                                            <div>
                                                <p class="font-sans font-semibold text-muted">Before</p>
                                                <pre class="whitespace-pre-wrap break-all">{{ json_encode($log->old_values, JSON_PRETTY_PRINT) }}</pre>
                                            </div>
                                        @endif
                                        @if ($log->new_values)
                                            <div>
                                                <p class="font-sans font-semibold text-muted">After</p>
                                                <pre class="whitespace-pre-wrap break-all">{{ json_encode($log->new_values, JSON_PRETTY_PRINT) }}</pre>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-8 text-center text-sm text-muted">
                                No activity log entries found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logs->hasPages())
            <div class="border-t border-border-warm/80 px-5 py-3">
                {{ $logs->links() }}
            </div>
        @endif
    </x-card>
</div>
@endsection
