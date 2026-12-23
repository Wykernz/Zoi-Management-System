<x-app-layout title="Kitchen Production" heading="Kitchen Production Queue">
    <x-card class="mb-6">
        <form method="GET" action="{{ route('production.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Search</label>
                <input
                    name="search"
                    type="text"
                    value="{{ $filters['search'] }}"
                    placeholder="Order reference or product name..."
                    class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                >
            </div>

            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Status</label>
                <select name="status" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                    <option value="open" @selected($filters['status'] === 'open')>Active Queue</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                    <option value="cancelled" @selected($filters['status'] === 'cancelled')>Cancelled</option>
                    <option value="all" @selected($filters['status'] === 'all')>All Tasks</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Assigned Staff</label>
                <select name="assigned_to" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                    <option value="">All Staff</option>
                    <option value="mine" @selected($filters['assigned_to'] === 'mine')>Assigned to Me</option>
                    <option value="unassigned" @selected($filters['assigned_to'] === 'unassigned')>Unassigned</option>
                    @foreach ($kitchenStaff as $staff)
                        <option value="{{ $staff->id }}" @selected($filters['assigned_to'] === (string) $staff->id)>{{ $staff->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Due Date</label>
                <input name="due_date" type="date" value="{{ $filters['due_date'] }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm">
            </div>

            <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-5">
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">
                    Apply Filters
                </button>
                <a href="{{ route('production.index') }}" class="rounded-lg border border-warm-border px-3.5 py-2 text-sm text-gray-600 hover:bg-cream">
                    Reset
                </a>
            </div>
        </form>
    </x-card>

    @if ($tasks->isEmpty())
        <x-card>
            <p class="py-8 text-center text-sm text-gray-500">No kitchen production tasks match your current filters.</p>
        </x-card>
    @else
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($tasks as $task)
                @php
                    $percent = $task->quantity_required > 0
                        ? min(100, (int) round(($task->quantity_completed / $task->quantity_required) * 100))
                        : 0;
                @endphp
                <div class="rounded-xl border border-warm-border bg-white p-5 shadow-xs">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold uppercase tracking-wider text-gold-dark">
                                {{ $task->order->order_reference }} · Due {{ $task->due_date->format('M d, Y') }}
                            </p>
                            <a href="{{ route('production.show', $task) }}" class="mt-1 block text-base font-semibold text-gray-900 hover:text-forest">
                                {{ $task->orderItem->product_name_snapshot }}
                            </a>
                            <p class="text-xs text-gray-500">{{ $task->orderItem->variant_name_snapshot }}</p>
                        </div>
                        <x-status-badge :enum="$task->status" />
                    </div>

                    @if ($task->orderItem->special_instructions || $task->order->special_instructions)
                        <div class="mt-3 rounded-lg bg-gold-soft/70 px-3 py-2 text-xs text-gray-700">
                            @if ($task->orderItem->special_instructions)
                                <p><span class="font-semibold">Item Note:</span> {{ $task->orderItem->special_instructions }}</p>
                            @endif
                            @if ($task->order->special_instructions)
                                <p><span class="font-semibold">Order Note:</span> {{ $task->order->special_instructions }}</p>
                            @endif
                        </div>
                    @endif

                    <div class="mt-4">
                        <div class="mb-1 flex items-center justify-between text-xs font-medium text-gray-600">
                            <span>Completed: {{ $task->quantity_completed }} / {{ $task->quantity_required }}</span>
                            <span>{{ $task->remainingQuantity() }} remaining</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-cream-dark">
                            <div class="h-full rounded-full bg-forest transition-all" style="width: {{ $percent }}%"></div>
                        </div>
                        @if ($task->quantity_rejected > 0)
                            <p class="mt-1 text-xs font-medium text-rose-700">Rejected / Rework logged: {{ $task->quantity_rejected }}</p>
                        @endif
                    </div>

                    <div class="mt-4 flex items-center justify-between gap-2 border-t border-warm-border pt-3 text-xs">
                        <span class="text-gray-500">
                            Assigned: <strong class="text-gray-800">{{ $task->assignedUser?->name ?: 'Unassigned' }}</strong>
                        </span>
                        <a
                            href="{{ route('production.show', $task) }}"
                            class="rounded-lg bg-forest px-3.5 py-2 font-semibold text-white hover:bg-forest-dark"
                        >
                            Open Task
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        @if ($tasks->hasPages())
            <div class="mt-6">
                {{ $tasks->links() }}
            </div>
        @endif
    @endif
</x-app-layout>
