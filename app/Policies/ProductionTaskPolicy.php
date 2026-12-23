<?php

namespace App\Policies;

use App\Enums\ProductionStatus;
use App\Models\ProductionTask;
use App\Models\User;

class ProductionTaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('production.view');
    }

    public function view(User $user, ProductionTask $task): bool
    {
        return $user->hasPermission('production.view');
    }

    public function assign(User $user, ProductionTask $task): bool
    {
        if ($task->status === ProductionStatus::Cancelled) {
            return false;
        }

        // Admins/managers can assign anyone; kitchen staff can self-claim unassigned tasks
        return $user->hasPermission('production.assign')
            || ($user->hasPermission('production.update') && $task->assigned_to === null);
    }

    public function updateProgress(User $user, ProductionTask $task): bool
    {
        if ($task->status === ProductionStatus::Cancelled) {
            return false;
        }

        if ($user->isAdmin() || $user->hasPermission('production.assign')) {
            return true;
        }

        return $user->hasPermission('production.update')
            && ($task->assigned_to === null || $task->assigned_to === $user->id);
    }
}
