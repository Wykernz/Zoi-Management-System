<?php

namespace App\Http\Controllers\Deliveries;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Deliveries\AssignDeliveryRequest;
use App\Http\Requests\Deliveries\UpdateDeliveryStatusRequest;
use App\Models\Delivery;
use App\Models\User;
use App\Services\DeliveryService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DeliveryController extends Controller
{
    public function __construct(
        private readonly DeliveryService $deliveryService,
        private readonly SettingService $settings,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Delivery::class);

        $user = $request->user();
        $canSeeAll = $user->isAdmin() || $user->hasPermission('deliveries.assign') || $user->hasPermission('fulfillment.view');

        $search = trim((string) $request->string('search'));
        $statusFilter = (string) $request->string('status', 'active');
        $methodFilter = (string) $request->string('method');
        $scheduledDate = (string) $request->string('scheduled_date');

        $deliveries = Delivery::with(['order.customer', 'assignedUser', 'confirmedBy'])
            ->when(! $canSeeAll, function ($query) use ($user) {
                $query->where(function ($sub) use ($user) {
                    $sub->where('assigned_to', $user->id)
                        ->orWhere('method', FulfillmentType::Pickup->value);
                });
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('recipient_name', 'like', "%{$search}%")
                        ->orWhere('recipient_phone', 'like', "%{$search}%")
                        ->orWhereHas('order', fn ($oq) => $oq->where('order_reference', 'like', "%{$search}%"));
                });
            })
            ->when($statusFilter === 'active', function ($q) {
                $q->whereNotIn('status', [
                    DeliveryStatus::Delivered->value,
                    DeliveryStatus::PickedUp->value,
                    DeliveryStatus::Cancelled->value,
                ]);
            })
            ->when(! in_array($statusFilter, ['active', 'all', ''], true), fn ($q) => $q->where('status', $statusFilter))
            ->when($methodFilter !== '', fn ($q) => $q->where('method', $methodFilter))
            ->when($scheduledDate !== '', fn ($q) => $q->whereDate('scheduled_date', $scheduledDate))
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time')
            ->paginate(20)
            ->withQueryString();

        return view('deliveries.index', [
            'deliveries' => $deliveries,
            'statuses' => DeliveryStatus::cases(),
            'methods' => FulfillmentType::cases(),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'method' => $methodFilter,
                'scheduled_date' => $scheduledDate,
            ],
        ]);
    }

    public function show(Delivery $delivery): View
    {
        Gate::authorize('view', $delivery);

        $delivery->load(['order.customer', 'order.items', 'assignedUser', 'confirmedBy']);

        $riders = User::where('is_active', true)
            ->whereHas('roles', fn ($rq) => $rq->whereIn('slug', ['delivery_staff', 'admin']))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('deliveries.show', [
            'delivery' => $delivery,
            'riders' => $riders,
            'requireFullPayment' => (bool) $this->settings->get('delivery.require_full_payment', false),
        ]);
    }

    public function assign(AssignDeliveryRequest $request, Delivery $delivery): RedirectResponse
    {
        $this->deliveryService->assignAndSchedule($delivery, $request->validated(), $request->user());

        return back()->with('success', 'Delivery assignment and schedule updated.');
    }

    public function updateStatus(UpdateDeliveryStatusRequest $request, Delivery $delivery): RedirectResponse
    {
        $newStatus = DeliveryStatus::from($request->validated('status'));

        $this->deliveryService->updateStatus(
            $delivery,
            $newStatus,
            $request->validated('remarks'),
            $request->user()
        );

        return back()->with('success', "Status updated to {$newStatus->label()}.");
    }
}
