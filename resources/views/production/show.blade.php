@php
    $percent = $task->quantity_required > 0
        ? min(100, (int) round(($task->quantity_completed / $task->quantity_required) * 100))
        : 0;
@endphp
<x-app-layout :title="'Kitchen — ' . $task->order->order_reference" :heading="$task->orderItem->product_name_snapshot">
    <x-slot:actions>
        <a href="{{ route('production.index') }}" class="rounded-lg border border-warm-border bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream">
            ← Back to Queue
        </a>
    </x-slot:actions>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <x-stat-card label="Required" :value="$task->quantity_required" accent="forest" />
        <x-stat-card label="Started" :value="$task->quantity_started" accent="gold" />
        <x-stat-card label="Completed (Good)" :value="$task->quantity_completed" accent="emerald" />
        <x-stat-card label="Remaining" :value="$task->remainingQuantity()" :accent="$task->remainingQuantity() > 0 ? 'amber' : 'emerald'" />
        <x-stat-card label="Rejected / Spoiled" :value="$task->quantity_rejected" :accent="$task->quantity_rejected > 0 ? 'rose' : 'forest'" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Task Details & Progress Bar --}}
            <x-card title="Production Details" :subtitle="$task->order->order_reference . ' · ' . $task->orderItem->variant_name_snapshot">
                <x-slot:header>
                    <x-status-badge :enum="$task->status" />
                </x-slot:header>

                <div class="mb-4">
                    <div class="mb-1 flex justify-between text-xs font-medium text-gray-600">
                        <span>Progress</span>
                        <span>{{ $percent }}%</span>
                    </div>
                    <div class="h-3 w-full overflow-hidden rounded-full bg-cream-dark">
                        <div class="h-full rounded-full bg-forest transition-all" style="width: {{ $percent }}%"></div>
                    </div>
                </div>

                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Customer Requested Date</dt>
                        <dd class="mt-0.5 font-medium text-gray-900">{{ $task->due_date->format('F d, Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Assigned Staff</dt>
                        <dd class="mt-0.5 font-medium text-gray-900">{{ $task->assignedUser?->name ?: 'Unassigned' }}</dd>
                    </div>
                    @if ($task->orderItem->special_instructions)
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium uppercase tracking-wider text-gold-dark">Item Preparation Note</dt>
                            <dd class="mt-0.5 rounded-lg bg-gold-soft/70 p-3 text-gray-800">{{ $task->orderItem->special_instructions }}</dd>
                        </div>
                    @endif
                    @if ($task->order->special_instructions)
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Order-Level Instructions</dt>
                            <dd class="mt-0.5 rounded-lg bg-cream p-3 text-gray-800">{{ $task->order->special_instructions }}</dd>
                        </div>
                    @endif
                </dl>

                <p class="mt-4 rounded-lg border border-warm-border bg-forest-soft/50 px-3.5 py-2 text-xs text-forest">
                    <strong>Note:</strong> Marking production completed notifies Fulfillment for independent quality checking. It does <em>not</em> automatically mark the order as fulfilled or ready for delivery.
                </p>
            </x-card>

            {{-- Record Batch Progress --}}
            @can('updateProgress', $task)
                <x-card title="Record Batch Progress" subtitle="Enter NEW units started, completed, or rejected in this batch (not cumulative totals).">
                    <form method="POST" action="{{ route('production.progress', $task) }}" class="space-y-4">
                        @csrf
                        @method('PATCH')

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="status" class="block text-sm font-medium text-gray-700">New Status</label>
                                <select id="status" name="status" required class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3.5 py-2 text-sm focus:border-forest focus:outline-none">
                                    @foreach ($statuses as $status)
                                        <option value="{{ $status->value }}" @selected(old('status', $task->status->value) === $status->value)>
                                            {{ $status->label() }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="quantity_started_delta" class="block text-sm font-medium text-gray-700">Additional Started (+)</label>
                                <input id="quantity_started_delta" name="quantity_started_delta" type="number" min="0" value="{{ old('quantity_started_delta', 0) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm">
                            </div>
                            <div>
                                <label for="quantity_completed_delta" class="block text-sm font-medium text-gray-700">Additional Completed Good (+)</label>
                                <input id="quantity_completed_delta" name="quantity_completed_delta" type="number" min="0" max="{{ $task->remainingQuantity() }}" value="{{ old('quantity_completed_delta', 0) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm">
                                <p class="mt-1 text-xs text-gray-400">Max remaining: {{ $task->remainingQuantity() }}</p>
                            </div>
                            <div>
                                <label for="quantity_rejected_delta" class="block text-sm font-medium text-gray-700">Additional Rejected / Spoiled (+)</label>
                                <input id="quantity_rejected_delta" name="quantity_rejected_delta" type="number" min="0" value="{{ old('quantity_rejected_delta', 0) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm">
                            </div>
                        </div>

                        <div>
                            <label for="remarks" class="block text-sm font-medium text-gray-700">Remarks (optional)</label>
                            <textarea id="remarks" name="remarks" rows="2" placeholder="e.g. First tray out of oven and cooled..." class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm">{{ old('remarks') }}</textarea>
                        </div>

                        <button type="submit" class="rounded-lg bg-forest px-5 py-2.5 text-sm font-semibold text-white hover:bg-forest-dark">
                            Save Batch Update
                        </button>
                    </form>
                </x-card>
            @endcan
        </div>

        {{-- Sidebar: Assignment & Batch History --}}
        <div class="space-y-6">
            @can('assign', $task)
                <x-card title="Task Assignment">
                    @if (auth()->user()->hasPermission('production.assign'))
                        <form method="POST" action="{{ route('production.assign', $task) }}" class="space-y-3">
                            @csrf
                            @method('PATCH')
                            <select name="assigned_to" class="block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                                <option value="">Unassigned</option>
                                @foreach ($kitchenStaff as $staff)
                                    <option value="{{ $staff->id }}" @selected($task->assigned_to === $staff->id)>{{ $staff->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="w-full rounded-lg bg-forest-soft px-4 py-2 text-sm font-semibold text-forest hover:bg-forest hover:text-white">
                                Update Assignee
                            </button>
                        </form>
                    @elseif ($task->assigned_to === null)
                        <form method="POST" action="{{ route('production.assign', $task) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="assigned_to" value="{{ auth()->id() }}">
                            <button type="submit" class="w-full rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-dark">
                                Claim This Task
                            </button>
                        </form>
                    @endif
                </x-card>
            @endcan

            <x-card title="Batch Update History">
                <ul class="space-y-3 text-xs">
                    @forelse ($task->updates as $update)
                        <li class="border-l-2 border-warm-border pl-3">
                            <p class="font-semibold text-gray-800">
                                {{ $update->previous_status->label() }} → {{ $update->new_status->label() }}
                            </p>
                            <p class="text-gray-600">
                                +{{ $update->quantity_started_delta }} started ·
                                +{{ $update->quantity_completed_delta }} done ·
                                +{{ $update->quantity_rejected_delta }} rejected
                            </p>
                            @if ($update->remarks)
                                <p class="mt-0.5 italic text-gray-600">{{ $update->remarks }}</p>
                            @endif
                            <p class="mt-0.5 text-gray-400">{{ $update->user->name }} · {{ $update->created_at->diffForHumans() }}</p>
                        </li>
                    @empty
                        <li class="text-gray-400">No batch updates logged yet.</li>
                    @endforelse
                </ul>
            </x-card>
        </div>
    </div>
</x-app-layout>
