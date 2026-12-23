<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductionStatus;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\ProductionTask;
use App\Models\ProductionUpdate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly ActivityLogService $activityLog,
    ) {}

    /**
     * Create a new multi-item order with snapshotted product prices and a delivery/pickup record.
     *
     * @param  array<string, mixed>  $data
     */
    public function createOrder(array $data, User $actor): Order
    {
        return DB::transaction(function () use ($data, $actor): Order {
            $customer = $this->resolveCustomer($data);

            $preparedItems = $this->prepareOrderItems($data['items']);
            $subtotal = round(array_sum(array_column($preparedItems, 'line_total')), 2);

            $discountAmount = round((float) ($data['discount_amount'] ?? 0), 2);
            $this->validateDiscount($discountAmount, $subtotal, $data['discount_reason'] ?? null, $actor);

            $fulfillmentType = FulfillmentType::from($data['fulfillment_type']);
            $deliveryFee = $fulfillmentType === FulfillmentType::Delivery
                ? round((float) ($data['delivery_fee'] ?? 0), 2)
                : 0.00;

            $totalAmount = max(0.00, round($subtotal - $discountAmount + $deliveryFee, 2));

            $order = Order::create([
                'order_reference' => $this->generateOrderReference(),
                'customer_id' => $customer->id,
                'created_by' => $actor->id,
                'fulfillment_type' => $fulfillmentType,
                'requested_date' => $data['requested_date'],
                'requested_time' => ! empty($data['requested_time']) ? $data['requested_time'] : null,
                'status' => OrderStatus::Pending,
                'payment_status' => PaymentStatus::Unpaid,
                'fulfillment_status' => FulfillmentStatus::Pending,
                'subtotal_amount' => $subtotal,
                'discount_amount' => $discountAmount,
                'discount_reason' => $discountAmount > 0 ? ($data['discount_reason'] ?? null) : null,
                'discount_approved_by' => $discountAmount > 0 ? $actor->id : null,
                'delivery_fee' => $deliveryFee,
                'total_amount' => $totalAmount,
                'amount_paid' => 0.00,
                'special_instructions' => ! empty($data['special_instructions']) ? $data['special_instructions'] : null,
            ]);

            foreach ($preparedItems as $itemData) {
                $order->items()->create($itemData);
            }

            Delivery::create([
                'order_id' => $order->id,
                'method' => $fulfillmentType,
                'recipient_name' => ! empty($data['recipient_name']) ? $data['recipient_name'] : $customer->name,
                'recipient_phone' => ! empty($data['recipient_phone']) ? $data['recipient_phone'] : $customer->phone,
                'delivery_address' => $fulfillmentType === FulfillmentType::Delivery
                    ? (! empty($data['delivery_address']) ? $data['delivery_address'] : $customer->address)
                    : null,
                'scheduled_date' => $data['requested_date'],
                'scheduled_time' => ! empty($data['requested_time']) ? $data['requested_time'] : null,
                'status' => DeliveryStatus::AwaitingFulfillment,
            ]);

            $this->activityLog->log(
                action: 'order.created',
                subject: $order,
                description: "Created order {$order->order_reference} for {$customer->name} (₱".number_format($totalAmount, 2).').',
                newValues: [
                    'order_reference' => $order->order_reference,
                    'customer_id' => $customer->id,
                    'total_amount' => $totalAmount,
                    'items_count' => count($preparedItems),
                ],
                actor: $actor,
            );

            if (! empty($data['confirm_immediately']) && $actor->can('confirm', $order)) {
                $order = $this->confirmOrder($order, $actor);
            }

            return $order->fresh(['customer', 'items', 'delivery', 'productionTasks']);
        });
    }

    /**
     * Confirm a pending/draft order and queue kitchen production tasks per configured rules.
     */
    public function confirmOrder(Order $order, User $actor): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->with(['items', 'delivery'])->firstOrFail();

            if (! in_array($lockedOrder->status, [OrderStatus::Draft, OrderStatus::Pending], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft or pending orders can be confirmed.',
                ]);
            }

            $oldStatus = $lockedOrder->status->value;

            $lockedOrder->update([
                'status' => OrderStatus::Confirmed,
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ]);

            $trigger = (string) $this->settings->get('production.auto_queue_trigger', 'on_confirmation');
            $shouldQueue = $trigger === 'on_confirmation'
                || ($trigger === 'on_down_payment' && (float) $lockedOrder->amount_paid > 0);

            $queuedCount = 0;
            if ($shouldQueue) {
                $queuedCount = $this->ensureProductionTasksQueued($lockedOrder);
            }

            $this->activityLog->log(
                action: 'order.confirmed',
                subject: $lockedOrder,
                description: "Confirmed order {$lockedOrder->order_reference}".($queuedCount > 0 ? " and queued {$queuedCount} kitchen task(s)." : '.'),
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => OrderStatus::Confirmed->value, 'queued_tasks' => $queuedCount],
                actor: $actor,
            );

            return $lockedOrder;
        });
    }

    /**
     * Update an order safely. Pending/draft orders can change items; confirmed/in-progress orders
     * (Admin-only) can update logistics/discounts without breaking historical item integrity.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateOrder(Order $order, array $data, User $actor): Order
    {
        return DB::transaction(function () use ($order, $data, $actor): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->with(['items', 'delivery', 'productionTasks'])->firstOrFail();

            if (in_array($lockedOrder->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Completed or cancelled orders cannot be edited.',
                ]);
            }

            $oldSnapshot = [
                'total_amount' => (float) $lockedOrder->total_amount,
                'requested_date' => $lockedOrder->requested_date->toDateString(),
                'fulfillment_type' => $lockedOrder->fulfillment_type->value,
            ];

            $isPendingOrDraft = in_array($lockedOrder->status, [OrderStatus::Draft, OrderStatus::Pending], true);

            if ($isPendingOrDraft && isset($data['items'])) {
                $preparedItems = $this->prepareOrderItems($data['items']);
                $lockedOrder->items()->delete();
                foreach ($preparedItems as $itemData) {
                    $lockedOrder->items()->create($itemData);
                }
                $subtotal = round(array_sum(array_column($preparedItems, 'line_total')), 2);
            } else {
                $subtotal = (float) $lockedOrder->subtotal_amount;
            }

            $discountAmount = round((float) ($data['discount_amount'] ?? $lockedOrder->discount_amount), 2);
            $this->validateDiscount($discountAmount, $subtotal, $data['discount_reason'] ?? $lockedOrder->discount_reason, $actor);

            $fulfillmentType = FulfillmentType::from($data['fulfillment_type']);
            $deliveryFee = $fulfillmentType === FulfillmentType::Delivery
                ? round((float) ($data['delivery_fee'] ?? 0), 2)
                : 0.00;

            $totalAmount = max(0.00, round($subtotal - $discountAmount + $deliveryFee, 2));

            if ($totalAmount < (float) $lockedOrder->amount_paid) {
                throw ValidationException::withMessages([
                    'discount_amount' => 'Order total cannot be lower than the amount already paid (₱'.number_format((float) $lockedOrder->amount_paid, 2).'). Issue a refund first if needed.',
                ]);
            }

            $paymentStatus = $lockedOrder->payment_status;
            if ((float) $lockedOrder->amount_paid > 0) {
                $paymentStatus = (float) $lockedOrder->amount_paid >= $totalAmount
                    ? PaymentStatus::FullyPaid
                    : PaymentStatus::PartiallyPaid;
            }

            $lockedOrder->update([
                'fulfillment_type' => $fulfillmentType,
                'requested_date' => $data['requested_date'],
                'requested_time' => ! empty($data['requested_time']) ? $data['requested_time'] : null,
                'subtotal_amount' => $subtotal,
                'discount_amount' => $discountAmount,
                'discount_reason' => $discountAmount > 0 ? ($data['discount_reason'] ?? $lockedOrder->discount_reason) : null,
                'discount_approved_by' => $discountAmount > 0 ? ($lockedOrder->discount_approved_by ?? $actor->id) : null,
                'delivery_fee' => $deliveryFee,
                'total_amount' => $totalAmount,
                'payment_status' => $paymentStatus,
                'special_instructions' => ! empty($data['special_instructions']) ? $data['special_instructions'] : null,
            ]);

            if ($lockedOrder->delivery) {
                $lockedOrder->delivery->update([
                    'method' => $fulfillmentType,
                    'recipient_name' => ! empty($data['recipient_name']) ? $data['recipient_name'] : $lockedOrder->delivery->recipient_name,
                    'recipient_phone' => ! empty($data['recipient_phone']) ? $data['recipient_phone'] : $lockedOrder->delivery->recipient_phone,
                    'delivery_address' => $fulfillmentType === FulfillmentType::Delivery
                        ? (! empty($data['delivery_address']) ? $data['delivery_address'] : $lockedOrder->delivery->delivery_address)
                        : null,
                    'scheduled_date' => $data['requested_date'],
                    'scheduled_time' => ! empty($data['requested_time']) ? $data['requested_time'] : null,
                ]);
            }

            // Sync due dates for open production tasks if requested date changed
            $lockedOrder->productionTasks()
                ->whereNotIn('status', [ProductionStatus::Completed->value, ProductionStatus::Cancelled->value])
                ->update(['due_date' => $data['requested_date']]);

            $this->activityLog->log(
                action: 'order.updated',
                subject: $lockedOrder,
                description: "Updated order {$lockedOrder->order_reference}.",
                oldValues: $oldSnapshot,
                newValues: [
                    'total_amount' => $totalAmount,
                    'requested_date' => $data['requested_date'],
                    'fulfillment_type' => $fulfillmentType->value,
                ],
                actor: $actor,
            );

            return $lockedOrder->fresh(['customer', 'items', 'delivery', 'productionTasks']);
        });
    }

    /**
     * Cancel an order atomically, cancelling open kitchen tasks and delivery while preserving payment history.
     */
    public function cancelOrder(Order $order, string $reason, User $actor): Order
    {
        return DB::transaction(function () use ($order, $reason, $actor): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($order->id)
                ->lockForUpdate()
                ->with(['productionTasks', 'delivery'])
                ->firstOrFail();

            if (in_array($lockedOrder->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'status' => 'This order can no longer be cancelled.',
                ]);
            }

            $oldStatus = $lockedOrder->status->value;

            $lockedOrder->update([
                'status' => OrderStatus::Cancelled,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);

            foreach ($lockedOrder->productionTasks as $task) {
                if ($task->status !== ProductionStatus::Cancelled) {
                    $prevStatus = $task->status;
                    $task->update([
                        'status' => ProductionStatus::Cancelled,
                        'remarks' => trim(($task->remarks ? $task->remarks."\n" : '')."Order cancelled: {$reason}"),
                    ]);

                    ProductionUpdate::create([
                        'production_task_id' => $task->id,
                        'user_id' => $actor->id,
                        'previous_status' => $prevStatus,
                        'new_status' => ProductionStatus::Cancelled,
                        'quantity_started_delta' => 0,
                        'quantity_completed_delta' => 0,
                        'quantity_rejected_delta' => 0,
                        'remarks' => "Order cancelled: {$reason}",
                    ]);
                }
            }

            if ($lockedOrder->delivery && $lockedOrder->delivery->status !== DeliveryStatus::Cancelled) {
                $lockedOrder->delivery->update([
                    'status' => DeliveryStatus::Cancelled,
                    'remarks' => trim(($lockedOrder->delivery->remarks ? $lockedOrder->delivery->remarks."\n" : '')."Order cancelled: {$reason}"),
                ]);
            }

            $this->activityLog->log(
                action: 'order.cancelled',
                subject: $lockedOrder,
                description: "Cancelled order {$lockedOrder->order_reference}. Reason: {$reason}",
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => OrderStatus::Cancelled->value, 'reason' => $reason],
                actor: $actor,
            );

            return $lockedOrder;
        });
    }

    /**
     * Create one ProductionTask per OrderItem if not already queued (idempotent).
     */
    public function ensureProductionTasksQueued(Order $order): int
    {
        $order->loadMissing('items');
        $created = 0;

        foreach ($order->items as $item) {
            $task = ProductionTask::firstOrCreate(
                ['order_item_id' => $item->id],
                [
                    'order_id' => $order->id,
                    'status' => ProductionStatus::Queued,
                    'quantity_required' => $item->quantity,
                    'quantity_started' => 0,
                    'quantity_completed' => 0,
                    'quantity_rejected' => 0,
                    'due_date' => $order->requested_date,
                ]
            );

            if ($task->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * Generate a unique sequential reference number (e.g., ZOI-20261223-0001).
     */
    protected function generateOrderReference(): string
    {
        $prefix = strtoupper((string) $this->settings->get('orders.reference_prefix', 'ZOI'));
        $datePart = now()->format('Ymd');
        $base = "{$prefix}-{$datePart}-";

        $latestRef = Order::withTrashed()
            ->where('order_reference', 'like', "{$base}%")
            ->lockForUpdate()
            ->orderByDesc('order_reference')
            ->value('order_reference');

        $nextNumber = 1;
        if ($latestRef) {
            $suffix = (int) substr($latestRef, strlen($base));
            $nextNumber = $suffix + 1;
        }

        return $base.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Resolve an existing customer or quick-register a new customer inline.
     *
     * @param  array<string, mixed>  $data
     */
    protected function resolveCustomer(array $data): Customer
    {
        if (! empty($data['customer_id'])) {
            return Customer::findOrFail($data['customer_id']);
        }

        return Customer::create([
            'name' => $data['new_customer_name'],
            'phone' => $data['new_customer_phone'],
            'email' => ! empty($data['new_customer_email']) ? $data['new_customer_email'] : null,
            'address' => ! empty($data['new_customer_address']) ? $data['new_customer_address'] : null,
        ]);
    }

    /**
     * Fetch authoritative prices from product_variants so client-side totals can never be tampered with.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    protected function prepareOrderItems(array $items): array
    {
        $variantIds = array_unique(array_map(fn (array $row) => (int) $row['product_variant_id'], $items));

        $variants = ProductVariant::with('product')
            ->whereIn('id', $variantIds)
            ->get()
            ->keyBy('id');

        $prepared = [];

        foreach ($items as $index => $row) {
            $variantId = (int) $row['product_variant_id'];
            $quantity = (int) $row['quantity'];

            /** @var ProductVariant|null $variant */
            $variant = $variants->get($variantId);

            if (! $variant || ! $variant->is_available || ! $variant->product || $variant->product->is_archived || ! $variant->product->is_available) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_variant_id" => 'One or more selected products/variants are no longer available.',
                ]);
            }

            $unitPrice = round((float) $variant->price, 2);

            $prepared[] = [
                'product_id' => $variant->product_id,
                'product_variant_id' => $variant->id,
                'product_name_snapshot' => $variant->product->name,
                'variant_name_snapshot' => $variant->name,
                'unit_price' => $unitPrice,
                'quantity' => $quantity,
                'line_total' => round($unitPrice * $quantity, 2),
                'special_instructions' => ! empty($row['special_instructions']) ? trim((string) $row['special_instructions']) : null,
            ];
        }

        return $prepared;
    }

    protected function validateDiscount(float $discountAmount, float $subtotal, ?string $reason, User $actor): void
    {
        if ($discountAmount <= 0) {
            return;
        }

        if (! $actor->hasPermission('orders.apply_discount')) {
            throw ValidationException::withMessages([
                'discount_amount' => 'You do not have permission to apply discounts.',
            ]);
        }

        if ($discountAmount > $subtotal) {
            throw ValidationException::withMessages([
                'discount_amount' => 'Discount cannot exceed the order subtotal.',
            ]);
        }

        if (empty(trim((string) $reason))) {
            throw ValidationException::withMessages([
                'discount_reason' => 'Please provide a brief reason for applying a discount.',
            ]);
        }

        if (! $actor->isAdmin()) {
            $maxPercent = (int) $this->settings->get('orders.order_staff_max_discount_percent', 10);
            $maxAllowed = round($subtotal * ($maxPercent / 100), 2);

            if ($discountAmount > $maxAllowed) {
                throw ValidationException::withMessages([
                    'discount_amount' => "Order Staff discounts are limited to {$maxPercent}% (max ₱".number_format($maxAllowed, 2).'). Ask an Administrator for larger discounts.',
                ]);
            }
        }
    }
}
