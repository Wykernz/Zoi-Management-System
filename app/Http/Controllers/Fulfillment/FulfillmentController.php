<?php

namespace App\Http\Controllers\Fulfillment;

use App\Enums\FulfillmentStatus;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fulfillment\ApproveFulfillmentExceptionRequest;
use App\Http\Requests\Fulfillment\StoreFulfillmentCheckRequest;
use App\Models\FulfillmentCheck;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\FulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class FulfillmentController extends Controller
{
    public function __construct(
        private readonly FulfillmentService $fulfillmentService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', FulfillmentCheck::class);

        $search = trim((string) $request->string('search'));
        $statusFilter = (string) $request->string('fulfillment_status', 'open');
        $requestedDate = (string) $request->string('requested_date');

        $orders = Order::with(['customer', 'items.productionTask', 'items.fulfillmentChecks', 'delivery'])
            ->whereIn('status', [OrderStatus::Confirmed->value, OrderStatus::InProgress->value, OrderStatus::Completed->value])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('order_reference', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($statusFilter === 'open', function ($q) {
                $q->whereIn('fulfillment_status', [FulfillmentStatus::Pending->value, FulfillmentStatus::PartiallyFulfilled->value]);
            })
            ->when($statusFilter === 'fulfilled', function ($q) {
                $q->whereIn('fulfillment_status', [FulfillmentStatus::Fulfilled->value, FulfillmentStatus::FulfilledWithException->value]);
            })
            ->when(! in_array($statusFilter, ['open', 'fulfilled', 'all', ''], true), fn ($q) => $q->where('fulfillment_status', $statusFilter))
            ->when($requestedDate !== '', fn ($q) => $q->whereDate('requested_date', $requestedDate))
            ->orderBy('requested_date')
            ->paginate(15)
            ->withQueryString();

        return view('fulfillment.index', [
            'orders' => $orders,
            'statuses' => FulfillmentStatus::cases(),
            'filters' => [
                'search' => $search,
                'fulfillment_status' => $statusFilter,
                'requested_date' => $requestedDate,
            ],
        ]);
    }

    public function show(Order $order): View
    {
        Gate::authorize('viewAny', FulfillmentCheck::class);

        $order->load([
            'customer',
            'delivery',
            'items.productionTask',
            'items.fulfillmentChecks.checker',
            'items.fulfillmentChecks.exceptionApprover',
        ]);

        return view('fulfillment.show', [
            'order' => $order,
        ]);
    }

    public function storeCheck(StoreFulfillmentCheckRequest $request, Order $order, OrderItem $item): RedirectResponse
    {
        $this->fulfillmentService->recordCheck($order, $item, $request->validated(), $request->user());

        return back()->with('success', "Fulfillment verification recorded for {$item->product_name_snapshot}.");
    }

    public function approveException(ApproveFulfillmentExceptionRequest $request, Order $order, OrderItem $item): RedirectResponse
    {
        $this->fulfillmentService->approveException(
            $order,
            $item,
            $request->validated('exception_reason'),
            $request->user()
        );

        return back()->with('success', "Approved fulfillment exception for {$item->product_name_snapshot}.");
    }
}
