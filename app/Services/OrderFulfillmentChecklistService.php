<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderFulfillmentStep;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderFulfillmentChecklistService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly ActivityLogService $activityLog,
    ) {}

    /**
     * Return the ordered 6-step checklist definitions for Delivery or Customer Pickup.
     *
     * @return list<array{step_key: string, label: string, sort_order: int}>
     */
    public function definitionsFor(FulfillmentType $type): array
    {
        $common = [
            ['step_key' => 'order_verified', 'label' => 'Order verified', 'sort_order' => 1],
            ['step_key' => 'items_checked', 'label' => 'Products and quantities checked', 'sort_order' => 2],
            ['step_key' => 'payment_verified', 'label' => 'Payment verified', 'sort_order' => 3],
            ['step_key' => 'order_packed', 'label' => 'Order packed', 'sort_order' => 4],
        ];

        if ($type === FulfillmentType::Delivery) {
            return [
                ...$common,
                ['step_key' => 'dispatched', 'label' => 'Dispatched', 'sort_order' => 5],
                ['step_key' => 'delivered', 'label' => 'Successfully delivered', 'sort_order' => 6],
            ];
        }

        return [
            ...$common,
            ['step_key' => 'ready_for_pickup', 'label' => 'Ready for pickup', 'sort_order' => 5],
            ['step_key' => 'picked_up', 'label' => 'Successfully picked up', 'sort_order' => 6],
        ];
    }

    /**
     * The final step key that completes the order for a given fulfillment method.
     */
    public function finalStepKey(FulfillmentType $type): string
    {
        return $type === FulfillmentType::Delivery ? 'delivered' : 'picked_up';
    }

    /**
     * Ensure an order has exactly the 6 checklist steps matching its current fulfillment type.
     * Preserves progress on the 4 shared steps when switching between Delivery and Pickup.
     *
     * @return Collection<int, OrderFulfillmentStep>
     */
    public function syncStepsForOrder(Order $order, ?User $actor = null): Collection
    {
        $definitions = $this->definitionsFor($order->fulfillment_type);
        $validKeys = array_column($definitions, 'step_key');

        // Remove method-specific steps that no longer belong to this fulfillment type
        $order->fulfillmentSteps()
            ->whereNotIn('step_key', $validKeys)
            ->delete();

        $existing = $order->fulfillmentSteps()->get()->keyBy('step_key');
        $isLegacyCompleted = $order->status === OrderStatus::Completed;

        foreach ($definitions as $def) {
            /** @var OrderFulfillmentStep|null $step */
            $step = $existing->get($def['step_key']);

            if ($step) {
                if ($step->label !== $def['label'] || $step->sort_order !== $def['sort_order']) {
                    $step->update([
                        'label' => $def['label'],
                        'sort_order' => $def['sort_order'],
                    ]);
                }

                continue;
            }

            $order->fulfillmentSteps()->create([
                'step_key' => $def['step_key'],
                'label' => $def['label'],
                'sort_order' => $def['sort_order'],
                'is_completed' => $isLegacyCompleted,
                'completed_by' => $isLegacyCompleted ? $actor?->id : null,
                'completed_at' => $isLegacyCompleted ? ($order->completed_at ?? now()) : null,
            ]);
        }

        return $order->fulfillmentSteps()->with('completedBy')->orderBy('sort_order')->get();
    }

    /**
     * Mark a step as completed silently (e.g., when confirming an order).
     */
    public function markStepCompletedIfExists(Order $order, string $stepKey, User $actor): void
    {
        $step = $order->fulfillmentSteps()->where('step_key', $stepKey)->first();

        if ($step && ! $step->is_completed) {
            $step->update([
                'is_completed' => true,
                'completed_by' => $actor->id,
                'completed_at' => now(),
            ]);
        }
    }

    /**
     * Toggle a fulfillment checklist step atomically and synchronize order & delivery statuses.
     *
     * @return array<string, mixed>
     */
    public function toggleStep(Order $order, string $stepKey, bool $completed, User $actor, bool $confirmed = false): array
    {
        return DB::transaction(function () use ($order, $stepKey, $completed, $actor, $confirmed): array {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($order->id)
                ->lockForUpdate()
                ->with(['delivery'])
                ->firstOrFail();

            if ($lockedOrder->status === OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'step' => 'Cancelled orders cannot update fulfillment checklist steps.',
                ]);
            }

            $this->syncStepsForOrder($lockedOrder, $actor);

            /** @var OrderFulfillmentStep|null $step */
            $step = $lockedOrder->fulfillmentSteps()->where('step_key', $stepKey)->first();

            if (! $step) {
                throw ValidationException::withMessages([
                    'step' => 'That checklist step does not belong to this order fulfillment method.',
                ]);
            }

            $finalKey = $this->finalStepKey($lockedOrder->fulfillment_type);

            if ($completed && $stepKey === $finalKey && ! $confirmed) {
                throw ValidationException::withMessages([
                    'confirm_completion' => 'Please confirm before marking this order as completed.',
                ]);
            }

            if ($completed && $stepKey === $finalKey) {
                $requireFullPayment = (bool) $this->settings->get('delivery.require_full_payment', false);
                if ($requireFullPayment && $lockedOrder->payment_status !== PaymentStatus::FullyPaid) {
                    throw ValidationException::withMessages([
                        'payment' => 'Full payment is required before marking this order as delivered or picked up (configured in Settings).',
                    ]);
                }
            }

            $step->update([
                'is_completed' => $completed,
                'completed_by' => $completed ? $actor->id : null,
                'completed_at' => $completed ? now() : null,
            ]);

            $steps = $lockedOrder->fulfillmentSteps()->with('completedBy')->orderBy('sort_order')->get();
            $this->syncStatusesFromSteps($lockedOrder, $steps, $actor);

            $completedCount = $steps->where('is_completed', true)->count();
            $totalCount = $steps->count();
            $percent = $totalCount > 0 ? (int) round(($completedCount / $totalCount) * 100) : 0;

            $actionLabel = $completed ? 'completed' : 'reopened';
            $this->activityLog->log(
                action: 'order.checklist_updated',
                subject: $lockedOrder,
                description: "Checklist step \"{$step->label}\" {$actionLabel} on {$lockedOrder->order_reference} ({$completedCount}/{$totalCount} • {$percent}%).",
                newValues: [
                    'step_key' => $step->step_key,
                    'is_completed' => $completed,
                    'progress_percent' => $percent,
                    'order_status' => $lockedOrder->status->value,
                ],
                actor: $actor,
            );

            return $this->formatPayload($lockedOrder, $steps);
        });
    }

    /**
     * Format the checklist state for Blade views and JSON responses.
     *
     * @param  Collection<int, OrderFulfillmentStep>  $steps
     * @return array<string, mixed>
     */
    public function formatPayload(Order $order, Collection $steps): array
    {
        $total = $steps->count();
        $completed = $steps->where('is_completed', true)->count();
        $percent = $total > 0 ? (int) round(($completed / $total) * 100) : 0;

        return [
            'order_id' => $order->id,
            'order_reference' => $order->order_reference,
            'fulfillment_type' => $order->fulfillment_type->value,
            'final_step_key' => $this->finalStepKey($order->fulfillment_type),
            'completed_count' => $completed,
            'pending_count' => max(0, $total - $completed),
            'total_count' => $total,
            'progress_percent' => $percent,
            'order_status' => $order->status->value,
            'order_status_label' => $order->status->label(),
            'order_status_badge' => $order->status->badgeClasses(),
            'fulfillment_status' => $order->fulfillment_status->value,
            'fulfillment_status_label' => $order->fulfillment_status->label(),
            'fulfillment_status_badge' => $order->fulfillment_status->badgeClasses(),
            'completed_at' => $order->completed_at?->format('M d, Y g:i A'),
            'steps' => $steps->map(fn (OrderFulfillmentStep $s): array => [
                'step_key' => $s->step_key,
                'label' => $s->label,
                'sort_order' => $s->sort_order,
                'is_completed' => (bool) $s->is_completed,
                'completed_by_name' => $s->completedBy?->name,
                'completed_at_formatted' => $s->completed_at?->format('M d, Y g:i A'),
                'is_final' => $s->step_key === $this->finalStepKey($order->fulfillment_type),
            ])->values()->all(),
        ];
    }

    /**
     * Synchronize order status, fulfillment status, and delivery status based on checked steps.
     *
     * @param  Collection<int, OrderFulfillmentStep>  $steps
     */
    private function syncStatusesFromSteps(Order $order, Collection $steps, User $actor): void
    {
        $byKey = $steps->keyBy('step_key');
        $isDone = fn (string $key): bool => (bool) ($byKey->get($key)?->is_completed ?? false);

        $isDelivery = $order->fulfillment_type === FulfillmentType::Delivery;
        $finalKey = $this->finalStepKey($order->fulfillment_type);
        $step5Key = $isDelivery ? 'dispatched' : 'ready_for_pickup';

        $completedCount = $steps->where('is_completed', true)->count();

        if ($isDone($finalKey)) {
            $order->status = OrderStatus::Completed;
            $order->fulfillment_status = FulfillmentStatus::Fulfilled;
            $order->completed_at = $order->completed_at ?? now();
            $deliveryStatus = $isDelivery ? DeliveryStatus::Delivered : DeliveryStatus::PickedUp;
        } elseif ($isDone($step5Key)) {
            $order->status = OrderStatus::InProgress;
            $order->fulfillment_status = FulfillmentStatus::Fulfilled;
            $order->completed_at = null;
            $deliveryStatus = $isDelivery ? DeliveryStatus::OutForDelivery : DeliveryStatus::ReadyForPickup;
        } elseif ($isDone('order_packed')) {
            $order->status = OrderStatus::InProgress;
            $order->fulfillment_status = FulfillmentStatus::Fulfilled;
            $order->completed_at = null;
            $deliveryStatus = $isDelivery ? DeliveryStatus::ReadyForDelivery : DeliveryStatus::ReadyForPickup;
        } elseif ($isDone('items_checked') || $isDone('payment_verified')) {
            $order->status = OrderStatus::InProgress;
            $order->fulfillment_status = FulfillmentStatus::PartiallyFulfilled;
            $order->completed_at = null;
            $deliveryStatus = DeliveryStatus::AwaitingFulfillment;
        } elseif ($isDone('order_verified')) {
            $order->status = OrderStatus::Confirmed;
            $order->fulfillment_status = FulfillmentStatus::PartiallyFulfilled;
            $order->completed_at = null;
            $order->confirmed_by = $order->confirmed_by ?? $actor->id;
            $order->confirmed_at = $order->confirmed_at ?? now();
            $deliveryStatus = DeliveryStatus::AwaitingFulfillment;
        } else {
            $order->status = $completedCount === 0 && ! $order->confirmed_at
                ? OrderStatus::Pending
                : OrderStatus::Confirmed;
            $order->fulfillment_status = FulfillmentStatus::Pending;
            $order->completed_at = null;
            $deliveryStatus = DeliveryStatus::AwaitingFulfillment;
        }

        $order->save();

        if ($order->delivery) {
            $deliveryUpdates = [
                'method' => $order->fulfillment_type,
                'status' => $deliveryStatus,
            ];

            if ($deliveryStatus === DeliveryStatus::OutForDelivery && ! $order->delivery->dispatched_at) {
                $deliveryUpdates['dispatched_at'] = now();
            }

            if (in_array($deliveryStatus, [DeliveryStatus::Delivered, DeliveryStatus::PickedUp], true)) {
                $deliveryUpdates['completed_at'] = $order->delivery->completed_at ?? now();
                $deliveryUpdates['confirmed_by'] = $order->delivery->confirmed_by ?? $actor->id;
            } else {
                $deliveryUpdates['completed_at'] = null;
            }

            $order->delivery->update($deliveryUpdates);
        }
    }
}
