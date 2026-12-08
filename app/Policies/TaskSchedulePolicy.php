<?php

namespace App\Policies;

use App\Models\TaskSchedule;
use App\Models\User;

class TaskSchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->canAssignTasks();
    }

    public function view(User $user, TaskSchedule $schedule): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return $user->isAdmin() || ($user->isAssigner() && $schedule->owner_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->canAssignTasks();
    }

    public function update(User $user, TaskSchedule $schedule): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return $user->isAdmin() || ($user->isAssigner() && $schedule->owner_id === $user->id);
    }

    public function transferOwnership(User $user, TaskSchedule $schedule): bool
    {
        return $user->is_active && $user->isAdmin();
    }
}
