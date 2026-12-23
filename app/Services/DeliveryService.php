<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly ActivityLogService $activityLog,
    ) {}

    /**
     * Assign a delivery rider and update schedule/recipient details.
     *
     * @param  array<string, mixed>  $data
     */
    public function assignAndSchedule(Delivery $delivery, array $data, User $actor): Delivery
    {
        return DB::transaction(function () use ($delivery, $data, $actor): Delivery {
            /** @var Delivery $lockedDelivery */
            $lockedDelivery = Delivery::whereKey($delivery->id)
                ->lockForUpdate()
                ->with('order')
                ->firstOrFail();

            if (in_array($lockedDelivery->status, [DeliveryStatus::Delivered, DeliveryStatus::PickedUp, DeliveryStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Completed or cancelled deliveries cannot be reassigned.',
                ]);
            }

            $assigneeId = ! empty($data['assigned_to']) ? (int) $data['assigned_to'] : null;
            $assigneeName = 'Unassigned';
            if ($assigneeId !== null) {
                $assignee = User::whereKey($assigneeId)->where('is_active', true)->first();
                if (! $assignee) {
                    throw ValidationException::withMessages([
                        'assigned_to' => 'Selected delivery staff member is not active.',
                    ]);
                }
                $assigneeName = $assignee->name;
            }

            $newStatus = $lockedDelivery->status;
            if ($lockedDelivery->status === DeliveryStatus::FailedDelivery && $lockedDelivery->order->fulfillment_status->isReadyForHandoff()) {
                $newStatus = DeliveryStatus::ReadyForDelivery;
            }

            $lockedDelivery->update([
                'assigned_to' => $assigneeId,
                'scheduled_date' => $data['scheduled_date'],
                'scheduled_time' => ! empty($data['scheduled_time']) ? $data['scheduled_time'] : null,
                'recipient_name' => ! empty($data['recipient_name']) ? $data['recipient_name'] : $lockedDelivery->recipient_name,
                'recipient_phone' => ! empty($data['recipient_phone']) ? $data['recipient_phone'] : $lockedDelivery->recipient_phone,
                'delivery_address' => $lockedDelivery->method === FulfillmentType::Delivery
                    ? (! empty($data['delivery_address']) ? $data['delivery_address'] : $lockedDelivery->delivery_address)
                    : null,
                'status' => $newStatus,
                'remarks' => ! empty($data['remarks']) ? trim((string) $data['remarks']) : $lockedDelivery->remarks,
            ]);

            $this->activityLog->log(
                action: 'delivery.assigned',
                subject: $lockedDelivery->order,
                description: "Updated schedule/assignment for {$lockedDelivery->order->order_reference} (assigned to {$assigneeName}).",
                newValues: [
                    'assigned_to' => $assigneeId,
                    'scheduled_date' => $data['scheduled_date'],
                    'status' => $newStatus->value,
                ],
                actor: $actor,
            );

            return $lockedDelivery->fresh(['order.customer', 'assignedUser', 'confirmedBy']);
        });
    }

    /**
     * Advance delivery or pickup status while enforcing the hard fulfillment gate,
     * method consistency, and optional full-payment-before-handoff policy.
     */
    public function updateStatus(Delivery $delivery, DeliveryStatus $newStatus, ?string $remarks, User $actor): Delivery
    {
        return DB::transaction(function () use ($delivery, $newStatus, $remarks, $actor): Delivery {
            /** @var Delivery $lockedDelivery */
            $lockedDelivery = Delivery::whereKey($delivery->id)
                ->lockForUpdate()
                ->with('order')
                ->firstOrFail();

            /** @var Order $order */
            $order = Order::whereKey($lockedDelivery->order_id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedDelivery->status, [DeliveryStatus::Delivered, DeliveryStatus::PickedUp, DeliveryStatus::Cancelled], true)
                || $order->status === OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'status' => 'This delivery/pickup can no longer be updated.',
                ]);
            }

            // Hard Fulfillment Gate
            $gatedStatuses = [
                DeliveryStatus::ReadyForPickup,
                DeliveryStatus::ReadyForDelivery,
                DeliveryStatus::OutForDelivery,
                DeliveryStatus::Delivered,
                DeliveryStatus::PickedUp,
            ];

            if (in_array($newStatus, $gatedStatuses, true) && ! $order->fulfillment_status->isReadyForHandoff()) {
                throw ValidationException::withMessages([
                    'status' => 'Fulfillment verification must be completed (or have an approved exception) before proceeding with delivery or pickup.',
                ]);
            }

            // Method consistency guard
            $allowedForPickup = [DeliveryStatus::ReadyForPickup, DeliveryStatus::PickedUp];
            $allowedForDelivery = [
                DeliveryStatus::ReadyForDelivery,
                DeliveryStatus::OutForDelivery,
                DeliveryStatus::Delivered,
                DeliveryStatus::FailedDelivery,
            ];

            if ($lockedDelivery->method === FulfillmentType::Pickup && ! in_array($newStatus, $allowedForPickup, true)) {
                throw ValidationException::withMessages([
                    'status' => 'Invalid status selected for a customer pickup order.',
                ]);
            }

            if ($lockedDelivery->method === FulfillmentType::Delivery && ! in_array($newStatus, $allowedForDelivery, true)) {
                throw ValidationException::withMessages([
                    'status' => 'Invalid status selected for a delivery order.',
                ]);
            }

            if ($newStatus === DeliveryStatus::FailedDelivery && empty(trim((string) $remarks))) {
                throw ValidationException::withMessages([
                    'remarks' => 'Please provide remarks explaining why the delivery failed.',
                ]);
            }

            // Optional payment-before-handoff gate controlled in Settings
            $isFinalHandoff = in_array($newStatus, [DeliveryStatus::Delivered, DeliveryStatus::PickedUp], true);
            $requireFullPayment = (bool) $this->settings->get('delivery.require_full_payment', false);

            if ($isFinalHandoff && $requireFullPayment && $order->remainingBalance() > 0) {
                throw ValidationException::withMessages([
                    'status' => 'Full payment is required before confirming handoff. Remaining balance: ₱'.number_format($order->remainingBalance(), 2).'.',
                ]);
            }

            $oldStatus = $lockedDelivery->status->value;
            $updates = [
                'status' => $newStatus,
                'remarks' => ! empty(trim((string) $remarks)) ? trim((string) $remarks) : $lockedDelivery->remarks,
            ];

            if ($newStatus === DeliveryStatus::OutForDelivery) {
                $updates['dispatched_at'] = now();
                $updates['attempt_count'] = $lockedDelivery->attempt_count + 1;
            }

            if ($isFinalHandoff) {
                $updates['confirmed_by'] = $actor->id;
                $updates['confirmed_at'] = now();
                $updates['attempt_count'] = max(1, $lockedDelivery->attempt_count);

                $order->update([
                    'status' => OrderStatus::Completed,
                    'completed_at' => now(),
                ]);
            }

            $lockedDelivery->update($updates);

            $action = $isFinalHandoff ? 'delivery.confirmed' : 'delivery.status_updated';
            $this->activityLog->log(
                action: $action,
                subject: $order,
                description: sprintf(
                    'Updated %s status for %s: %s → %s.',
                    strtolower($lockedDelivery->method->label()),
                    $order->order_reference,
                    DeliveryStatus::from($oldStatus)->label(),
                    $newStatus->label()
                ),
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => $newStatus->value, 'remarks' => $remarks],
                actor: $actor,
            );

            return $lockedDelivery->fresh(['order.customer', 'assignedUser', 'confirmedBy']);
        });
    }
}
