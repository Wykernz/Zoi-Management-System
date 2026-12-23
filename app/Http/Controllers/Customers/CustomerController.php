<?php

namespace App\Http\Controllers\Customers;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Models\Customer;
use App\Services\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Customer::class);

        $search = trim((string) $request->string('search'));

        $customers = Customer::query()
            ->withCount(['orders' => fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled->value)])
            ->withSum(['orders as total_purchases' => fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled->value)], 'total_amount')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('customers.index', [
            'customers' => $customers,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Customer::class);

        return view('customers.create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        Gate::authorize('create', Customer::class);

        $customer = Customer::create($request->validated());

        $this->activityLog->log(
            action: 'customer.created',
            subject: $customer,
            description: "Added customer {$customer->name}.",
            actor: $request->user(),
        );

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', "Customer \"{$customer->name}\" has been added.");
    }

    public function show(Customer $customer): View
    {
        Gate::authorize('view', $customer);

        $orders = $customer->orders()
            ->with('delivery')
            ->latest()
            ->paginate(10);

        $totalPurchases = $customer->totalPurchases();
        $totalPaid = (float) $customer->orders()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->sum('amount_paid');
        $outstandingBalance = max(0.0, round($totalPurchases - $totalPaid, 2));

        return view('customers.show', [
            'customer' => $customer,
            'orders' => $orders,
            'totalPurchases' => $totalPurchases,
            'outstandingBalance' => $outstandingBalance,
        ]);
    }

    public function edit(Customer $customer): View
    {
        Gate::authorize('update', $customer);

        return view('customers.edit', [
            'customer' => $customer,
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $customer->update($request->validated());

        $this->activityLog->log(
            action: 'customer.updated',
            subject: $customer,
            description: "Updated customer {$customer->name}.",
            actor: $request->user(),
        );

        return redirect()
            ->route('customers.show', $customer)
            ->with('success', "Customer \"{$customer->name}\" has been updated.");
    }

    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize('archive', $customer);

        $customer->delete(); // Soft delete preserves historical order references

        $this->activityLog->log(
            action: 'customer.archived',
            subject: $customer,
            description: "Archived customer {$customer->name}.",
            actor: $request->user(),
        );

        return redirect()
            ->route('customers.index')
            ->with('success', "Customer \"{$customer->name}\" has been archived.");
    }
}
