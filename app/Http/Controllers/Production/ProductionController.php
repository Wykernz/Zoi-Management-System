<?php

namespace App\Http\Controllers\Production;

use App\Enums\ProductionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\AssignProductionTaskRequest;
use App\Http\Requests\Production\UpdateProductionProgressRequest;
use App\Models\ProductionTask;
use App\Models\User;
use App\Services\ProductionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProductionController extends Controller
{
    public function __construct(
        private readonly ProductionService $productionService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ProductionTask::class);

        $search = trim((string) $request->string('search'));
        $statusFilter = (string) $request->string('status', 'open');
        $assigneeFilter = (string) $request->string('assigned_to');
        $dueDate = (string) $request->string('due_date');

        $tasks = ProductionTask::with(['order.customer', 'orderItem', 'assignedUser'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->whereHas('order', fn ($oq) => $oq->where('order_reference', 'like', "%{$search}%"))
                        ->orWhereHas('orderItem', fn ($iq) => $iq->where('product_name_snapshot', 'like', "%{$search}%"));
                });
            })
            ->when($statusFilter === 'open', function ($q) {
                $q->whereNotIn('status', [ProductionStatus::Completed->value, ProductionStatus::Cancelled->value]);
            })
            ->when(! in_array($statusFilter, ['open', 'all', ''], true), fn ($q) => $q->where('status', $statusFilter))
            ->when($assigneeFilter === 'mine', fn ($q) => $q->where('assigned_to', $request->user()->id))
            ->when($assigneeFilter === 'unassigned', fn ($q) => $q->whereNull('assigned_to'))
            ->when(is_numeric($assigneeFilter), fn ($q) => $q->where('assigned_to', (int) $assigneeFilter))
            ->when($dueDate !== '', fn ($q) => $q->whereDate('due_date', $dueDate))
            ->orderBy('due_date')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        $kitchenStaff = User::where('is_active', true)
            ->whereHas('roles', fn ($rq) => $rq->whereIn('slug', ['kitchen_staff', 'admin']))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('production.index', [
            'tasks' => $tasks,
            'statuses' => array_filter(ProductionStatus::cases(), fn ($s) => $s !== ProductionStatus::Cancelled),
            'kitchenStaff' => $kitchenStaff,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'assigned_to' => $assigneeFilter,
                'due_date' => $dueDate,
            ],
        ]);
    }

    public function show(ProductionTask $task): View
    {
        Gate::authorize('view', $task);

        $task->load(['order.customer', 'orderItem.fulfillmentChecks', 'assignedUser', 'updates.user']);

        $kitchenStaff = User::where('is_active', true)
            ->whereHas('roles', fn ($rq) => $rq->whereIn('slug', ['kitchen_staff', 'admin']))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('production.show', [
            'task' => $task,
            'statuses' => array_filter(ProductionStatus::cases(), fn ($s) => $s !== ProductionStatus::Cancelled),
            'kitchenStaff' => $kitchenStaff,
        ]);
    }

    public function assign(AssignProductionTaskRequest $request, ProductionTask $task): RedirectResponse
    {
        $assigneeId = $request->filled('assigned_to') ? (int) $request->validated('assigned_to') : null;
        $this->productionService->assignTask($task, $assigneeId, $request->user());

        return back()->with('success', 'Production task assignment updated.');
    }

    public function recordProgress(UpdateProductionProgressRequest $request, ProductionTask $task): RedirectResponse
    {
        $this->productionService->recordProgress($task, $request->validated(), $request->user());

        return back()->with('success', 'Production progress saved.');
    }
}
