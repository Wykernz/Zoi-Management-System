<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ProductionStatus;
use App\Models\ProductionTask;
use App\Models\ProductionUpdate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductionService
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    /**
     * Assign (or self-claim) a kitchen production task.
     */
    public function assignTask(ProductionTask $task, ?int $assigneeId, User $actor): ProductionTask
    {
        return DB::transaction(function () use ($task, $assigneeId, $actor): ProductionTask {
            /** @var ProductionTask $lockedTask */
            $lockedTask = ProductionTask::whereKey($task->id)
                ->lockForUpdate()
                ->with(['order', 'orderItem'])
                ->firstOrFail();

            if ($lockedTask->status === ProductionStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'status' => 'Cancelled production tasks cannot be reassigned.',
                ]);
            }

            if (! $actor->hasPermission('production.assign')) {
                if (! $actor->hasPermission('production.update') || $lockedTask->assigned_to !== null || $assigneeId !== $actor->id) {
                    throw ValidationException::withMessages([
                        'assigned_to' => 'You can only claim unassigned production tasks for yourself.',
                    ]);
                }
            }

            $assigneeName = 'Unassigned';
            if ($assigneeId !== null) {
                $assignee = User::whereKey($assigneeId)->where('is_active', true)->first();
                if (! $assignee) {
                    throw ValidationException::withMessages([
                        'assigned_to' => 'Selected staff member is not active or does not exist.',
                    ]);
                }
                $assigneeName = $assignee->name;
            }

            $previousAssignee = $lockedTask->assigned_to;
            $lockedTask->update(['assigned_to' => $assigneeId]);

            $this->activityLog->log(
                action: 'production.assigned',
                subject: $lockedTask->order,
                description: "Assigned {$lockedTask->orderItem->product_name_snapshot} ({$lockedTask->order->order_reference}) to {$assigneeName}.",
                oldValues: ['assigned_to' => $previousAssignee],
                newValues: ['assigned_to' => $assigneeId],
                actor: $actor,
            );

            return $lockedTask->fresh(['order.customer', 'orderItem', 'assignedUser', 'updates.user']);
        });
    }

    /**
     * Record incremental batch production progress (supports partial quantities and rework).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordProgress(ProductionTask $task, array $data, User $actor): ProductionTask
    {
        return DB::transaction(function () use ($task, $data, $actor): ProductionTask {
            /** @var ProductionTask $lockedTask */
            $lockedTask = ProductionTask::whereKey($task->id)
                ->lockForUpdate()
                ->with(['order', 'orderItem'])
                ->firstOrFail();

            if ($lockedTask->status === ProductionStatus::Cancelled || $lockedTask->order->status === OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot update a cancelled production task.',
                ]);
            }

            $startedDelta = max(0, (int) ($data['quantity_started_delta'] ?? 0));
            $completedDelta = max(0, (int) ($data['quantity_completed_delta'] ?? 0));
            $rejectedDelta = max(0, (int) ($data['quantity_rejected_delta'] ?? 0));
            $remarks = ! empty($data['remarks']) ? trim((string) $data['remarks']) : null;

            $newCompleted = $lockedTask->quantity_completed + $completedDelta;
            $newRejected = $lockedTask->quantity_rejected + $rejectedDelta;

            if ($newCompleted > $lockedTask->quantity_required) {
                throw ValidationException::withMessages([
                    'quantity_completed_delta' => 'Completed quantity cannot exceed the required quantity ('.$lockedTask->quantity_required.').',
                ]);
            }

            // Started units may exceed required quantity when rework replaces rejected/spoiled items
            $newStarted = max($lockedTask->quantity_started + $startedDelta, $newCompleted + $newRejected);
            $effectiveStartedDelta = $newStarted - $lockedTask->quantity_started;

            $previousStatus = $lockedTask->status;
            $requestedStatus = ProductionStatus::from($data['status']);

            if ($requestedStatus === ProductionStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'status' => 'Production tasks cannot be cancelled directly here. Cancel the order instead.',
                ]);
            }

            if ($requestedStatus === ProductionStatus::Completed && $newCompleted < $lockedTask->quantity_required) {
                $remaining = $lockedTask->quantity_required - $newCompleted;
                throw ValidationException::withMessages([
                    'status' => "Cannot mark task Completed while {$remaining} unit(s) remain unfinished.",
                ]);
            }

            $newStatus = $requestedStatus;
            if ($newCompleted === $lockedTask->quantity_required && $newStatus !== ProductionStatus::QualityChecking) {
                $newStatus = ProductionStatus::Completed;
            } elseif ($previousStatus === ProductionStatus::Queued && $newStatus === ProductionStatus::Queued && ($effectiveStartedDelta > 0 || $completedDelta > 0)) {
                $newStatus = ProductionStatus::Preparing;
            }

            $startedAt = $lockedTask->started_at;
            if ($startedAt === null && ($newStatus !== ProductionStatus::Queued || $newStarted > 0 || $newCompleted > 0)) {
                $startedAt = now();
            }

            $completedAt = $newStatus === ProductionStatus::Completed
                ? ($lockedTask->completed_at ?? now())
                : null;

            $lockedTask->update([
                'assigned_to' => $lockedTask->assigned_to ?? $actor->id,
                'status' => $newStatus,
                'quantity_started' => $newStarted,
                'quantity_completed' => $newCompleted,
                'quantity_rejected' => $newRejected,
                'started_at' => $startedAt,
                'completed_at' => $completedAt,
                'remarks' => $remarks ?? $lockedTask->remarks,
            ]);

            ProductionUpdate::create([
                'production_task_id' => $lockedTask->id,
                'user_id' => $actor->id,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'quantity_started_delta' => $effectiveStartedDelta,
                'quantity_completed_delta' => $completedDelta,
                'quantity_rejected_delta' => $rejectedDelta,
                'remarks' => $remarks,
            ]);

            // Move Order from Confirmed -> InProgress once kitchen begins work.
            // IMPORTANT: Do NOT mark order fulfilled or unlock delivery here!
            if ($lockedTask->order->status === OrderStatus::Confirmed && $newStatus !== ProductionStatus::Queued) {
                $lockedTask->order->update(['status' => OrderStatus::InProgress]);
            }

            $this->activityLog->log(
                action: 'production.updated',
                subject: $lockedTask->order,
                description: sprintf(
                    'Updated production for %s (%s): %s → %s (%d/%d completed, %d rejected).',
                    $lockedTask->orderItem->product_name_snapshot,
                    $lockedTask->order->order_reference,
                    $previousStatus->label(),
                    $newStatus->label(),
                    $newCompleted,
                    $lockedTask->quantity_required,
                    $newRejected
                ),
                oldValues: ['status' => $previousStatus->value, 'completed' => $lockedTask->quantity_completed - $completedDelta],
                newValues: ['status' => $newStatus->value, 'completed' => $newCompleted, 'rejected' => $newRejected],
                actor: $actor,
            );

            return $lockedTask->fresh(['order.customer', 'orderItem', 'assignedUser', 'updates.user']);
        });
    }
}
