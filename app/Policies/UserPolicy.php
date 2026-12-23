<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('staff.manage');
    }

    public function view(User $user, User $target): bool
    {
        return $user->hasPermission('staff.manage') || $user->id === $target->id;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('staff.manage');
    }

    public function update(User $user, User $target): bool
    {
        return $user->hasPermission('staff.manage');
    }

    /**
     * Prevent administrators from locking themselves out by deactivating their own account.
     */
    public function toggleActive(User $user, User $target): bool
    {
        if ($user->id === $target->id) {
            return false;
        }

        return $user->hasPermission('staff.manage');
    }
}
