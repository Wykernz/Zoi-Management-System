<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentCheckStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Enums\ProductionStatus;
use App\Models\FulfillmentCheck;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductionTask;
use App\Models\ProductionUpdate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FulfillmentService
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    /**
     * Record an independent quality-control & quantity verification check for an order item.
     * Supports partial fulfillment and automatically sends damaged/rejected units back to kitchen rework.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordCheck(Order $order, OrderItem $item, array $data, User $actor): FulfillmentCheck
    {
        return DB::transaction(function () use ($order, $item, $data, $actor): FulfillmentCheck {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($order->id)
                ->lockForUpdate()
                ->with(['items.productionTask', 'items.fulfillmentChecks', 'delivery'])
                ->firstOrFail();

            if ($item->order_id !== $lockedOrder->id) {
                throw ValidationException::withMessages([
                    'order_item_id' => 'The specified order item does not belong to this order.',
                ]);
            }

            if (in_array($lockedOrder->status, [OrderStatus::Draft, OrderStatus::Pending, OrderStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only confirmed or in-progress orders can undergo fulfillment verification.',
                ]);
            }

            /** @var OrderItem $lockedItem */
            $lockedItem = $lockedOrder->items->firstWhere('id', $item->id);

            $verified = max(0, (int) ($data['quantity_verified'] ?? 0));
            $missing = max(0, (int) ($data['quantity_missing'] ?? 0));
            $damaged = max(0, (int) ($data['quantity_damaged'] ?? 0));
            $rejected = max(0, (int) ($data['quantity_rejected'] ?? 0));
            $remarks = ! empty($data['remarks']) ? trim((string) $data['remarks']) : null;

            if (($verified + $missing + $damaged + $rejected) === 0) {
                throw ValidationException::withMessages([
                    'quantity_verified' => 'Enter at least one verified, missing, damaged, or rejected quantity.',
                ]);
            }

            if (($missing + $damaged + $rejected) > 0 && empty($remarks)) {
                throw ValidationException::withMessages([
                    'remarks' => 'Please add remarks explaining the missing, damaged, or rejected items.',
                ]);
            }

            $alreadyVerified = (int) $lockedItem->fulfillmentChecks->sum('quantity_verified');
            $remainingToVerify = max(0, $lockedItem->quantity - $alreadyVerified);
            $kitchenCompleted = (int) ($lockedItem->productionTask?->quantity_completed ?? 0);
            $availableToInspect = max(0, $kitchenCompleted - $alreadyVerified);

            if ($verified > $remainingToVerify) {
                throw ValidationException::withMessages([
                    'quantity_verified' => "Verified quantity cannot exceed the remaining ordered quantity ({$remainingToVerify}).",
                ]);
            }

            if ($verified > $availableToInspect) {
                throw ValidationException::withMessages([
                    'quantity_verified' => "Cannot verify more units than the kitchen has completed and handed over ({$availableToInspect} available).",
                ]);
            }

            if (($verified + $damaged + $rejected) > $availableToInspect) {
                throw ValidationException::withMessages([
                    'quantity_verified' => "Verified + damaged + rejected units cannot exceed kitchen-completed units awaiting inspection ({$availableToInspect}).",
                ]);
            }

            $checkStatus = match (true) {
                ($missing + $damaged + $rejected) > 0 => FulfillmentCheckStatus::Discrepancy,
                ($alreadyVerified + $verified) >= $lockedItem->quantity => FulfillmentCheckStatus::Verified,
                default => FulfillmentCheckStatus::Partial,
            };

            $check = FulfillmentCheck::create([
                'order_id' => $lockedOrder->id,
                'order_item_id' => $lockedItem->id,
                'checked_by' => $actor->id,
                'quantity_verified' => $verified,
                'quantity_missing' => $missing,
                'quantity_damaged' => $damaged,
                'quantity_rejected' => $rejected,
                'check_status' => $checkStatus,
                'is_exception' => false,
                'remarks' => $remarks,
                'checked_at' => now(),
            ]);

            // Rework loopback: damaged or rejected units return to the kitchen task for replacement
            $reworkUnits = $damaged + $rejected;
            if ($reworkUnits > 0 && $lockedItem->productionTask) {
                /** @var ProductionTask $task */
                $task = ProductionTask::whereKey($lockedItem->productionTask->id)->lockForUpdate()->firstOrFail();
                $prevStatus = $task->status;
                $adjustedCompleted = max($alreadyVerified + $verified, $task->quantity_completed - $reworkUnits);
                $newTaskStatus = $adjustedCompleted < $task->quantity_required
                    ? ProductionStatus::Preparing
                    : $task->status;

                $task->update([
                    'quantity_completed' => $adjustedCompleted,
                    'quantity_rejected' => $task->quantity_rejected + $reworkUnits,
                    'status' => $newTaskStatus,
                    'completed_at' => $newTaskStatus === ProductionStatus::Completed ? $task->completed_at : null,
                ]);

                ProductionUpdate::create([
                    'production_task_id' => $task->id,
                    'user_id' => $actor->id,
                    'previous_status' => $prevStatus,
                    'new_status' => $newTaskStatus,
                    'quantity_started_delta' => 0,
                    'quantity_completed_delta' => 0,
                    'quantity_rejected_delta' => $reworkUnits,
                    'remarks' => "Fulfillment QC returned {$reworkUnits} unit(s) for rework. ".($remarks ?? ''),
                ]);
            }

            $this->recalculateOrderFulfillmentStatus($lockedOrder);

            $this->activityLog->log(
                action: 'fulfillment.checked',
                subject: $lockedOrder,
                description: sprintf(
                    'Verified %d unit(s) of %s on %s (missing: %d, damaged: %d, rejected: %d).',
                    $verified,
                    $lockedItem->product_name_snapshot,
                    $lockedOrder->order_reference,
                    $missing,
                    $damaged,
                    $rejected
                ),
                newValues: [
                    'order_item_id' => $lockedItem->id,
                    'verified' => $verified,
                    'fulfillment_status' => $lockedOrder->fulfillment_status->value,
                ],
                actor: $actor,
            );

            return $check;
        });
    }

    /**
     * Record an authorized Administrator exception allowing an order item to pass fulfillment.
     */
    public function approveException(Order $order, OrderItem $item, string $reason, User $actor): FulfillmentCheck
    {
        return DB::transaction(function () use ($order, $item, $reason, $actor): FulfillmentCheck {
            if (! $actor->hasPermission('fulfillment.approve_exception')) {
                throw ValidationException::withMessages([
                    'exception_reason' => 'Only authorized administrators can approve fulfillment exceptions.',
                ]);
            }

            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($order->id)
                ->lockForUpdate()
                ->with(['items.fulfillmentChecks', 'delivery'])
                ->firstOrFail();

            if ($item->order_id !== $lockedOrder->id) {
                throw ValidationException::withMessages([
                    'order_item_id' => 'The specified order item does not belong to this order.',
                ]);
            }

            if (in_array($lockedOrder->status, [OrderStatus::Draft, OrderStatus::Pending, OrderStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Exceptions can only be approved on confirmed or in-progress orders.',
                ]);
            }

            $check = FulfillmentCheck::create([
                'order_id' => $lockedOrder->id,
                'order_item_id' => $item->id,
                'checked_by' => $actor->id,
                'quantity_verified' => 0,
                'quantity_missing' => 0,
                'quantity_damaged' => 0,
                'quantity_rejected' => 0,
                'check_status' => FulfillmentCheckStatus::ExceptionApproved,
                'is_exception' => true,
                'exception_approved_by' => $actor->id,
                'exception_reason' => trim($reason),
                'remarks' => 'Approved exception: '.trim($reason),
                'checked_at' => now(),
            ]);

            $this->recalculateOrderFulfillmentStatus($lockedOrder);

            $this->activityLog->log(
                action: 'fulfillment.exception_approved',
                subject: $lockedOrder,
                description: "Approved fulfillment exception for {$item->product_name_snapshot} on {$lockedOrder->order_reference}. Reason: {$reason}",
                newValues: [
                    'order_item_id' => $item->id,
                    'exception_reason' => $reason,
                    'fulfillment_status' => $lockedOrder->fulfillment_status->value,
                ],
                actor: $actor,
            );

            return $check;
        });
    }

    /**
     * Roll up item-level checks into orders.fulfillment_status and unlock Delivery/Pickup when ready.
     */
    public function recalculateOrderFulfillmentStatus(Order $order): void
    {
        $order->load(['items.fulfillmentChecks', 'delivery']);

        $allSatisfied = $order->items->isNotEmpty();
        $anyProgress = false;
        $hasException = false;

        foreach ($order->items as $item) {
            $verified = (int) $item->fulfillmentChecks->sum('quantity_verified');
            $itemHasException = $item->fulfillmentChecks->contains('is_exception', true);

            if ($verified > 0 || $itemHasException) {
                $anyProgress = true;
            }
            if ($itemHasException) {
                $hasException = true;
            }

            if ($verified < $item->quantity && ! $itemHasException) {
                $allSatisfied = false;
            }
        }

        $newStatus = match (true) {
            $allSatisfied && $hasException => FulfillmentStatus::FulfilledWithException,
            $allSatisfied => FulfillmentStatus::Fulfilled,
            $anyProgress => FulfillmentStatus::PartiallyFulfilled,
            default => FulfillmentStatus::Pending,
        };

        $order->update(['fulfillment_status' => $newStatus]);

        // Unlock delivery/pickup ONLY once the fulfillment gate is passed
        if (
            $newStatus->isReadyForHandoff()
            && $order->delivery
            && $order->delivery->status === DeliveryStatus::AwaitingFulfillment
        ) {
            $nextDeliveryStatus = $order->delivery->method === FulfillmentType::Pickup
                ? DeliveryStatus::ReadyForPickup
                : DeliveryStatus::ReadyForDelivery;

            $order->delivery->update(['status' => $nextDeliveryStatus]);
        }
    }
}
