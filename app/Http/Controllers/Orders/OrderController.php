<?php

namespace App\Http\Controllers\Orders;

use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\CancelOrderRequest;
use App\Http\Requests\Orders\StoreOrderRequest;
use App\Http\Requests\Orders\UpdateOrderRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\OrderFulfillmentChecklistService;
use App\Services\OrderService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly OrderFulfillmentChecklistService $checklistService,
        private readonly SettingService $settings,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Order::class);

        $search = trim((string) $request->string('search'));
        $statusFilter = (string) $request->string('status');
        $paymentFilter = (string) $request->string('payment_status');
        $typeFilter = (string) $request->string('fulfillment_type');
        $dateFilter = (string) $request->string('requested_date');

        $orders = Order::with(['customer', 'delivery', 'fulfillmentSteps'])
            ->withCount('items')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('order_reference', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%");
                        });
                });
            })
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($paymentFilter !== '', fn ($q) => $q->where('payment_status', $paymentFilter))
            ->when($typeFilter !== '', fn ($q) => $q->where('fulfillment_type', $typeFilter))
            ->when($dateFilter !== '', fn ($q) => $q->whereDate('requested_date', $dateFilter))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('orders.index', [
            'orders' => $orders,
            'statuses' => OrderStatus::cases(),
            'paymentStatuses' => PaymentStatus::cases(),
            'fulfillmentTypes' => FulfillmentType::cases(),
            'methodCounts' => [
                'all' => Order::count(),
                'delivery' => Order::where('fulfillment_type', FulfillmentType::Delivery->value)->count(),
                'pickup' => Order::where('fulfillment_type', FulfillmentType::Pickup->value)->count(),
            ],
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'payment_status' => $paymentFilter,
                'fulfillment_type' => $typeFilter,
                'requested_date' => $dateFilter,
            ],
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Order::class);

        return view('orders.create', [
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'phone', 'address']),
            'selectedCustomerId' => $request->integer('customer_id') ?: null,
            'variants' => $this->availableVariantsForSelect(),
            'defaultDeliveryFee' => (float) $this->settings->get('orders.default_delivery_fee', 150.00),
        ]);
    }

    public function store(StoreOrderRequest $request): RedirectResponse
    {
        Gate::authorize('create', Order::class);

        $order = $this->orderService->createOrder($request->validated(), $request->user());

        return redirect()
            ->route('orders.show', $order)
            ->with('success', "Order {$order->order_reference} has been created.");
    }

    public function show(Request $request, Order $order): View
    {
        Gate::authorize('view', $order);

        $steps = $this->checklistService->syncStepsForOrder($order, $request->user());

        $order->load([
            'customer',
            'creator',
            'confirmedBy',
            'cancelledBy',
            'discountApprover',
            'items',
            'payments.recordedBy',
            'payments.voidedBy',
            'delivery',
            'activityLogs.user',
        ]);

        return view('orders.show', [
            'order' => $order,
            'checklist' => $this->checklistService->formatPayload($order, $steps),
            'paymentMethods' => PaymentMethod::cases(),
            'paymentIdempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function edit(Order $order): View
    {
        Gate::authorize('update', $order);

        $order->load(['customer', 'items', 'delivery']);

        return view('orders.edit', [
            'order' => $order,
            'variants' => $this->availableVariantsForSelect(),
            'canEditItems' => in_array($order->status, [OrderStatus::Draft, OrderStatus::Pending], true),
            'defaultDeliveryFee' => (float) $this->settings->get('orders.default_delivery_fee', 150.00),
        ]);
    }

    public function update(UpdateOrderRequest $request, Order $order): RedirectResponse
    {
        $updated = $this->orderService->updateOrder($order, $request->validated(), $request->user());

        return redirect()
            ->route('orders.show', $updated)
            ->with('success', "Order {$updated->order_reference} has been updated.");
    }

    public function confirm(Request $request, Order $order): RedirectResponse
    {
        Gate::authorize('confirm', $order);

        $confirmed = $this->orderService->confirmOrder($order, $request->user());

        return redirect()
            ->route('orders.show', $confirmed)
            ->with('success', "Order {$confirmed->order_reference} has been confirmed.");
    }

    public function cancel(CancelOrderRequest $request, Order $order): RedirectResponse
    {
        $cancelled = $this->orderService->cancelOrder(
            $order,
            $request->validated('cancellation_reason'),
            $request->user()
        );

        return redirect()
            ->route('orders.show', $cancelled)
            ->with('success', "Order {$cancelled->order_reference} has been cancelled.");
    }

    public function toggleFulfillmentStep(Request $request, Order $order, string $stepKey): JsonResponse|RedirectResponse
    {
        Gate::authorize('view', $order);

        $validated = $request->validate([
            'is_completed' => ['required', 'boolean'],
            'confirm_completion' => ['nullable', 'boolean'],
        ]);

        try {
            $payload = $this->checklistService->toggleStep(
                order: $order,
                stepKey: $stepKey,
                completed: (bool) $validated['is_completed'],
                actor: $request->user(),
                confirmed: $request->boolean('confirm_completion'),
            );
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => collect($exception->errors())->flatten()->first() ?? 'Could not update checklist step.',
                    'errors' => $exception->errors(),
                ], 422);
            }

            throw $exception;
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $payload['progress_percent'] === 100
                    ? "Order {$order->order_reference} is now completed."
                    : 'Fulfillment checklist updated.',
                'checklist' => $payload,
            ]);
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Fulfillment checklist updated.');
    }

    /**
     * @return list<array{id: int, label: string, price: float}>
     */
    private function availableVariantsForSelect(): array
    {
        return ProductVariant::with('product.category')
            ->where('is_available', true)
            ->whereHas('product', fn ($q) => $q->where('is_archived', false)->where('is_available', true))
            ->get()
            ->sortBy(fn (ProductVariant $v) => $v->product->category->name.' '.$v->product->name.' '.$v->name)
            ->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'label' => "{$v->product->name} — {$v->name} (₱".number_format((float) $v->price, 2).')',
                'price' => (float) $v->price,
            ])
            ->values()
            ->all();
    }
}
