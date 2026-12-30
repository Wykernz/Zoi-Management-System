<?php

namespace App\Services;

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
    ) {}

    /**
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

    public function finalStepKey(FulfillmentType $type): string
    {
        return $type === FulfillmentType::Delivery ? 'delivered' : 'picked_up';
    }

    /**
     * @return Collection<int, OrderFulfillmentStep>
     */
    public function syncStepsForOrder(Order $order, ?User $actor = null): Collection
    {
        $definitions = $this->definitionsFor($order->fulfillment_type);
        $validKeys = array_column($definitions, 'step_key');

        $order->fulfillmentSteps()->whereNotIn('step_key', $validKeys)->delete();

        $existing = $order->fulfillmentSteps()->withTrashed()->get()->keyBy('step_key');
        $isLegacyCompleted = $order->status === OrderStatus::Completed;

        foreach ($definitions as $def) {
            $step = $existing->get($def['step_key']);
            if ($step) {
                if ($step->trashed()) {
                    $step->restore();
                }
                if ($step->label !== $def['label'] || $step->sort_order !== $def['sort_order']) {
                    $step->update(['label' => $def['label'], 'sort_order' => $def['sort_order']]);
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

        return $order->fulfillmentSteps()->orderBy('sort_order')->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function toggleStep(Order $order, string $stepKey, bool $completed, User $actor, bool $confirmed = false): array
    {
        return DB::transaction(function () use ($order, $stepKey, $completed, $actor, $confirmed): array {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status === OrderStatus::Cancelled) {
                throw ValidationException::withMessages(['step' => 'Cancelled orders cannot update fulfillment steps.']);
            }

            $this->syncStepsForOrder($lockedOrder, $actor);

            $step = $lockedOrder->fulfillmentSteps()->where('step_key', $stepKey)->first();
            if (! $step) {
                throw ValidationException::withMessages(['step' => 'Invalid checklist step for this fulfillment method.']);
            }

            $finalKey = $this->finalStepKey($lockedOrder->fulfillment_type);
            if ($completed && $stepKey === $finalKey && ! $confirmed) {
                throw ValidationException::withMessages(['confirm_completion' => 'Please confirm before marking this order as completed.']);
            }

            if ($completed && $stepKey === $finalKey) {
                $requireFullPayment = (bool) $this->settings->get('delivery.require_full_payment', false);
                if ($requireFullPayment && $lockedOrder->payment_status !== PaymentStatus::FullyPaid) {
                    throw ValidationException::withMessages(['payment' => 'Full payment is required before completing this order.']);
                }
            }

            $step->update([
                'is_completed' => $completed,
                'completed_by' => $completed ? $actor->id : null,
                'completed_at' => $completed ? now() : null,
            ]);

            $steps = $lockedOrder->fulfillmentSteps()->orderBy('sort_order')->get();
            $this->syncOrderStatusFromSteps($lockedOrder, $steps, $actor);

            return [
                'order_id' => $lockedOrder->id,
                'status' => $lockedOrder->status->value,
                'fulfillment_status' => $lockedOrder->fulfillment_status->value,
                'completed_at' => $lockedOrder->completed_at?->toIso8601ZuluString(),
                'progress_percent' => $lockedOrder->fulfillmentProgressPercent(),
                'steps' => $steps->values()->toArray(),
            ];
        });
    }

    /**
     * @param  Collection<int, OrderFulfillmentStep>  $steps
     */
    private function syncOrderStatusFromSteps(Order $order, Collection $steps, User $actor): void
    {
        $byKey = $steps->keyBy('step_key');
        $isDone = fn (string $k): bool => (bool) ($byKey->get($k)?->is_completed ?? false);
        $isDelivery = $order->fulfillment_type === FulfillmentType::Delivery;
        $finalKey = $this->finalStepKey($order->fulfillment_type);
        $step5Key = $isDelivery ? 'dispatched' : 'ready_for_pickup';

        if ($isDone($finalKey)) {
            $order->status = OrderStatus::Completed;
            $order->fulfillment_status = FulfillmentStatus::Fulfilled;
            $order->completed_at = $order->completed_at ?? now();
        } elseif ($isDone($step5Key) || $isDone('order_packed')) {
            $order->status = OrderStatus::InProgress;
            $order->fulfillment_status = FulfillmentStatus::Fulfilled;
            $order->completed_at = null;
        } elseif ($isDone('items_checked') || $isDone('payment_verified')) {
            $order->status = OrderStatus::InProgress;
            $order->fulfillment_status = FulfillmentStatus::PartiallyFulfilled;
            $order->completed_at = null;
        } elseif ($isDone('order_verified')) {
            $order->status = OrderStatus::Confirmed;
            $order->fulfillment_status = FulfillmentStatus::PartiallyFulfilled;
            $order->confirmed_at = $order->confirmed_at ?? now();
            $order->completed_at = null;
        } else {
            $order->status = $order->confirmed_at ? OrderStatus::Confirmed : OrderStatus::Pending;
            $order->fulfillment_status = FulfillmentStatus::Pending;
            $order->completed_at = null;
        }

        $order->save();
    }
}
