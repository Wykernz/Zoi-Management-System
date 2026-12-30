<?php

namespace App\Http\Controllers\Api;

use App\Enums\FulfillmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\OrderFulfillmentChecklistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderFulfillmentChecklistService $checklistService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->string('search'));
        $status = (string) $request->string('status');
        $type = (string) $request->string('fulfillment_type');

        $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $orders = Order::with([
            'customer:id,name,phone',
            'items:id,order_id,product_name_snapshot,variant_name_snapshot,unit_price,quantity,line_total',
            'fulfillmentSteps:id,order_id,step_key,label,sort_order,is_completed,completed_at',
        ])
            ->when($search !== '', function ($q) use ($search, $likeOp) {
                $q->where(function ($sub) use ($search, $likeOp) {
                    $sub->where('order_reference', $likeOp, "%{$search}%")
                        ->orWhereHas('customer', fn ($cq) => $cq->where('name', $likeOp, "%{$search}%"));
                });
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($type !== '', fn ($q) => $q->where('fulfillment_type', $type))
            ->latest()
            ->paginate(25);

        return response()->json($orders);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'uuid'],
            'customer_id' => ['required', 'uuid', 'exists:customers,id'],
            'fulfillment_type' => ['required', Rule::enum(FulfillmentType::class)],
            'requested_date' => ['required', 'date'],
            'requested_time' => ['nullable', 'string', 'max:20'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_reason' => ['nullable', 'string', 'max:255'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'special_instructions' => ['nullable', 'string', 'max:1000'],
            'recipient_name' => ['nullable', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['nullable', 'uuid'],
            'items.*.product_variant_id' => ['required', 'uuid', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.special_instructions' => ['nullable', 'string', 'max:500'],
        ]);

        $idempotencyKey = trim((string) $request->header('Idempotency-Key', ''));
        if ($idempotencyKey !== '') {
            $existingKey = IdempotencyKey::where('key', $idempotencyKey)->first();
            if ($existingKey) {
                return response()->json($existingKey->response_body, $existingKey->status_code);
            }
        }

        $orderId = $data['id'] ?? (string) Str::uuid();
        $createOrder = function (?string $forcedReference = null) use ($data, $request, $orderId) {
            return DB::transaction(function () use ($data, $request, $orderId, $forcedReference) {
                $variants = ProductVariant::with('product')
                    ->whereIn('id', array_column($data['items'], 'product_variant_id'))
                    ->get()
                    ->keyBy('id');

                $prepared = [];
                $subtotal = 0.0;

                foreach ($data['items'] as $row) {
                    /** @var ProductVariant $variant */
                    $variant = $variants->get($row['product_variant_id']);
                    $unitPrice = round((float) $variant->price, 2);
                    $qty = (int) $row['quantity'];
                    $lineTotal = round($unitPrice * $qty, 2);
                    $subtotal += $lineTotal;

                    $prepared[] = [
                        'id' => $row['id'] ?? (string) Str::uuid(),
                        'product_id' => $variant->product_id,
                        'product_variant_id' => $variant->id,
                        'product_name_snapshot' => $variant->product->name,
                        'variant_name_snapshot' => $variant->name,
                        'unit_price' => $unitPrice,
                        'quantity' => $qty,
                        'line_total' => $lineTotal,
                        'special_instructions' => $row['special_instructions'] ?? null,
                    ];
                }

                $subtotal = round($subtotal, 2);
                $discount = round((float) ($data['discount_amount'] ?? 0), 2);
                $fulfillmentType = FulfillmentType::from($data['fulfillment_type']);
                $deliveryFee = $fulfillmentType === FulfillmentType::Delivery ? round((float) ($data['delivery_fee'] ?? 0), 2) : 0.0;
                $total = max(0.0, round($subtotal - $discount + $deliveryFee, 2));

                $order = Order::create([
                    'id' => $orderId,
                    'order_reference' => $forcedReference ?? $this->generateReference(),
                    'customer_id' => $data['customer_id'],
                    'created_by' => $request->user()->id,
                    'fulfillment_type' => $fulfillmentType,
                    'requested_date' => $data['requested_date'],
                    'requested_time' => $data['requested_time'] ?? null,
                    'status' => OrderStatus::Pending,
                    'payment_status' => PaymentStatus::Unpaid,
                    'fulfillment_status' => FulfillmentStatus::Pending,
                    'subtotal_amount' => $subtotal,
                    'discount_amount' => $discount,
                    'discount_reason' => $discount > 0 ? ($data['discount_reason'] ?? null) : null,
                    'delivery_fee' => $deliveryFee,
                    'total_amount' => $total,
                    'amount_paid' => 0.00,
                    'special_instructions' => $data['special_instructions'] ?? null,
                    'recipient_name' => $data['recipient_name'] ?? null,
                    'recipient_phone' => $data['recipient_phone'] ?? null,
                    'delivery_address' => $data['delivery_address'] ?? null,
                ]);

                foreach ($prepared as $item) {
                    $order->items()->create($item);
                }

                $this->checklistService->syncStepsForOrder($order, $request->user());

                return $order->load(['customer', 'items', 'fulfillmentSteps', 'payments']);
            });
        };

        try {
            $order = $createOrder();
        } catch (Throwable $e) {
            $code = (string) $e->getCode();
            $msg = strtolower($e->getMessage());
            if (($code === '23505' || str_contains($msg, 'unique constraint')) && str_contains($msg, 'order_reference')) {
                $fallbackRef = 'ORD-'.now()->format('Ymd').'-'.strtoupper(substr($orderId, 0, 6));
                $order = $createOrder($fallbackRef);
            } else {
                throw $e;
            }
        }

        if ($idempotencyKey !== '') {
            IdempotencyKey::insertOrIgnore([
                'key' => $idempotencyKey,
                'user_id' => $request->user()?->id,
                'method' => 'POST',
                'path' => 'api/orders',
                'status_code' => 201,
                'response_body' => json_encode($order->toArray()),
                'created_at' => now()->format('Y-m-d H:i:s'),
            ]);
        }

        return response()->json($order, 201);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json($order->load(['customer', 'items', 'fulfillmentSteps', 'payments']));
    }

    public function update(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'fulfillment_type' => ['sometimes', Rule::enum(FulfillmentType::class)],
            'requested_date' => ['sometimes', 'date'],
            'requested_time' => ['nullable', 'string', 'max:20'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_reason' => ['nullable', 'string', 'max:255'],
            'special_instructions' => ['nullable', 'string', 'max:1000'],
            'recipient_name' => ['nullable', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
        ]);

        if (in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['status' => 'Completed or cancelled orders cannot be edited.']);
        }

        DB::transaction(function () use ($order, $data, $request) {
            $type = isset($data['fulfillment_type']) ? FulfillmentType::from($data['fulfillment_type']) : $order->fulfillment_type;
            $discount = round((float) ($data['discount_amount'] ?? $order->discount_amount), 2);
            $deliveryFee = $type === FulfillmentType::Delivery ? round((float) ($data['delivery_fee'] ?? $order->delivery_fee), 2) : 0.0;
            $total = max(0.0, round((float) $order->subtotal_amount - $discount + $deliveryFee, 2));

            $order->update(array_merge($data, [
                'fulfillment_type' => $type,
                'discount_amount' => $discount,
                'delivery_fee' => $deliveryFee,
                'total_amount' => $total,
            ]));

            $this->checklistService->syncStepsForOrder($order, $request->user());
        });

        return response()->json($order->fresh(['customer', 'items', 'fulfillmentSteps', 'payments']));
    }

    public function confirm(Request $request, Order $order): JsonResponse
    {
        if (! in_array($order->status, [OrderStatus::Draft, OrderStatus::Pending], true)) {
            throw ValidationException::withMessages(['status' => 'Only draft or pending orders can be confirmed.']);
        }

        DB::transaction(function () use ($order, $request) {
            $order->update([
                'status' => OrderStatus::Confirmed,
                'confirmed_at' => now(),
            ]);

            $this->checklistService->syncStepsForOrder($order, $request->user());
            $step = $order->fulfillmentSteps()->where('step_key', 'order_verified')->first();
            if ($step && ! $step->is_completed) {
                $step->update(['is_completed' => true, 'completed_by' => $request->user()->id, 'completed_at' => now()]);
            }
        });

        return response()->json($order->fresh(['customer', 'items', 'fulfillmentSteps']));
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:500'],
        ]);

        if (in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['status' => 'This order can no longer be cancelled.']);
        }

        DB::transaction(function () use ($order, $data) {
            $order->update([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $data['cancellation_reason'],
            ]);
        });

        return response()->json($order->fresh(['customer', 'items', 'fulfillmentSteps']));
    }

    public function toggleChecklistStep(Request $request, Order $order, string $stepKey): JsonResponse
    {
        $data = $request->validate([
            'is_completed' => ['required', 'boolean'],
            'confirm_completion' => ['nullable', 'boolean'],
        ]);

        $payload = $this->checklistService->toggleStep(
            order: $order,
            stepKey: $stepKey,
            completed: (bool) $data['is_completed'],
            actor: $request->user(),
            confirmed: $request->boolean('confirm_completion'),
        );

        return response()->json($payload);
    }

    public function destroy(Order $order): JsonResponse
    {
        $order->delete();

        return response()->json(['message' => 'Order deleted.', 'id' => $order->id]);
    }

    private function generateReference(): string
    {
        $existing = Order::withTrashed()->pluck('order_reference');
        $next = $existing->count() + 1;

        foreach ($existing as $ref) {
            if (preg_match('/^Order\s+(\d+)$/i', (string) $ref, $m)) {
                $next = max($next, ((int) $m[1]) + 1);
            }
        }

        while (Order::withTrashed()->where('order_reference', "Order {$next}")->exists()) {
            $next++;
        }

        return "Order {$next}";
    }
}
