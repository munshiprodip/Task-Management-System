<?php

namespace App\Policies;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Task $task): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->canAssignTasks()) {
            return true;
        }

        if ($user->isReceptionist() && $task->created_by === $user->id) {
            return true;
        }

        return $task->hasActiveAssignee($user->id);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->canCreateTasks();
    }

    public function update(User $user, Task $task): bool
    {
        return $this->isOwnerOrAdmin($user, $task) && $task->status->allowsContentEdit();
    }

    public function manageAssignments(User $user, Task $task): bool
    {
        return $this->isOwnerOrAdmin($user, $task) && $task->status->allowsContentEdit();
    }

    public function comment(User $user, Task $task): bool
    {
        if (! $user->is_active || ! $task->status->allowsCommentOrAttachment()) {
            return false;
        }

        if ($user->canAssignTasks()) {
            return true;
        }

        return $task->hasActiveAssignee($user->id);
    }

    public function claim(User $user): bool
    {
        return $user->is_active;
    }

    public function start(User $user, Task $task): bool
    {
        return $user->is_active
            && $task->hasActiveAssignee($user->id)
            && $task->status === TaskStatus::Assigned;
    }

    public function resolve(User $user, Task $task): bool
    {
        return $user->is_active
            && $task->hasActiveAssignee($user->id)
            && in_array($task->status, [TaskStatus::Assigned, TaskStatus::InProgress], true);
    }

    public function requestReassignment(User $user, Task $task): bool
    {
        return $user->is_active
            && $task->hasActiveAssignee($user->id)
            && in_array($task->status, [TaskStatus::Assigned, TaskStatus::InProgress], true);
    }

    public function decideReassignment(User $user, Task $task): bool
    {
        return $this->isOwnerOrAdmin($user, $task);
    }

    public function complete(User $user, Task $task): bool
    {
        return $this->isOwnerOrAdmin($user, $task) && $task->status === TaskStatus::Resolved;
    }

    public function returnToWork(User $user, Task $task): bool
    {
        return $this->isOwnerOrAdmin($user, $task) && $task->status === TaskStatus::Resolved;
    }

    public function reopen(User $user, Task $task): bool
    {
        return $this->isOwnerOrAdmin($user, $task) && $task->status === TaskStatus::Completed;
    }

    public function cancel(User $user, Task $task): bool
    {
        return $this->isOwnerOrAdmin($user, $task) && ! $task->status->isTerminal();
    }

    public function transferOwnership(User $user, Task $task): bool
    {
        return $user->is_active && $user->isAdmin() && ! $task->status->isTerminal();
    }

    private function isOwnerOrAdmin(User $user, Task $task): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return $user->isAdmin() || ($user->isAssigner() && ($task->isOwnedBy($user) || $task->assigned_by === null));
    }
}
