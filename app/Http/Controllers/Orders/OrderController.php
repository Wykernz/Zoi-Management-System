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
use App\Services\OrderService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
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

        $orders = Order::with(['customer', 'delivery'])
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

        $variants = $this->availableVariantsForSelect();

        return view('orders.create', [
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'phone', 'address']),
            'selectedCustomerId' => $request->integer('customer_id') ?: null,
            'variants' => $variants,
            'defaultDeliveryFee' => (float) $this->settings->get('orders.default_delivery_fee', 150.00),
            'maxDiscountPercent' => (int) $this->settings->get('orders.order_staff_max_discount_percent', 10),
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

    public function show(Order $order): View
    {
        Gate::authorize('view', $order);

        $order->load([
            'customer',
            'creator',
            'confirmedBy',
            'cancelledBy',
            'discountApprover',
            'items.productionTask',
            'items.fulfillmentChecks',
            'payments.recordedBy',
            'payments.voidedBy',
            'delivery.assignedUser',
            'activityLogs.user',
        ]);

        return view('orders.show', [
            'order' => $order,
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
            'maxDiscountPercent' => (int) $this->settings->get('orders.order_staff_max_discount_percent', 10),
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
