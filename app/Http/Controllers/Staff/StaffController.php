<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreStaffRequest;
use App\Http\Requests\Staff\UpdateStaffRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->string('search'));
        $roleFilter = trim((string) $request->string('role'));

        $staffMembers = User::with('roles')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($roleFilter !== '', function ($query) use ($roleFilter) {
                $query->whereHas('roles', fn ($roleQuery) => $roleQuery->where('slug', $roleFilter));
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('staff.index', [
            'staffMembers' => $staffMembers,
            'roles' => Role::orderBy('name')->get(),
            'search' => $search,
            'roleFilter' => $roleFilter,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', User::class);

        return view('staff.create', [
            'roles' => Role::withCount('permissions')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreStaffRequest $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validated();

        $staff = DB::transaction(function () use ($validated, $request): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'phone' => $validated['phone'] ?? null,
                'password' => $validated['password'],
                'is_active' => true,
            ]);

            $user->roles()->sync($validated['roles']);

            $roleNames = Role::whereIn('id', $validated['roles'])->pluck('name')->all();

            $this->activityLog->log(
                action: 'staff.created',
                subject: $user,
                description: "Created staff account for {$user->name}.",
                newValues: [
                    'email' => $user->email,
                    'roles' => $roleNames,
                ],
                actor: $request->user(),
            );

            return $user;
        });

        return redirect()
            ->route('staff.index')
            ->with('success', "Staff account for {$staff->name} has been created.");
    }

    public function edit(User $staff): View
    {
        Gate::authorize('update', $staff);

        $staff->load('roles');

        return view('staff.edit', [
            'staff' => $staff,
            'roles' => Role::withCount('permissions')->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateStaffRequest $request, User $staff): RedirectResponse
    {
        Gate::authorize('update', $staff);

        $validated = $request->validated();
        $adminRoleId = Role::where('slug', 'admin')->value('id');

        // Prevent the currently logged-in administrator from removing their own Admin role
        if (
            $request->user()->id === $staff->id
            && $adminRoleId
            && ! in_array((int) $adminRoleId, array_map('intval', $validated['roles']), true)
        ) {
            return back()
                ->withInput()
                ->withErrors(['roles' => 'You cannot remove the Administrator role from your own account.']);
        }

        DB::transaction(function () use ($validated, $staff, $request): void {
            $oldRoles = $staff->roles()->pluck('name')->all();
            $oldEmail = $staff->email;

            $attributes = [
                'name' => $validated['name'],
                'email' => strtolower($validated['email']),
                'phone' => $validated['phone'] ?? null,
            ];

            if (! empty($validated['password'])) {
                $attributes['password'] = $validated['password'];
            }

            $staff->update($attributes);
            $staff->roles()->sync($validated['roles']);

            $newRoles = Role::whereIn('id', $validated['roles'])->pluck('name')->all();

            $this->activityLog->log(
                action: 'staff.updated',
                subject: $staff,
                description: "Updated staff account for {$staff->name}.",
                oldValues: ['email' => $oldEmail, 'roles' => $oldRoles],
                newValues: ['email' => $staff->email, 'roles' => $newRoles],
                actor: $request->user(),
            );
        });

        return redirect()
            ->route('staff.index')
            ->with('success', "Staff account for {$staff->name} has been updated.");
    }

    public function toggleActive(Request $request, User $staff): RedirectResponse
    {
        Gate::authorize('toggleActive', $staff);

        $previousStatus = $staff->is_active;
        $newStatus = ! $previousStatus;

        DB::transaction(function () use ($staff, $previousStatus, $newStatus, $request): void {
            $staff->update(['is_active' => $newStatus]);

            $this->activityLog->log(
                action: $newStatus ? 'staff.activated' : 'staff.deactivated',
                subject: $staff,
                description: ($newStatus ? 'Activated' : 'Deactivated')." staff account for {$staff->name}.",
                oldValues: ['is_active' => $previousStatus],
                newValues: ['is_active' => $newStatus],
                actor: $request->user(),
            );
        });

        $label = $newStatus ? 'activated' : 'deactivated';

        return back()->with('success', "{$staff->name}'s account has been {$label}.");
    }
}
