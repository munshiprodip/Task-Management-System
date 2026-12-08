<?php

namespace App\Policies;

use App\Models\TaskAttachment;
use App\Models\User;

class TaskAttachmentPolicy
{
    public function view(User $user, TaskAttachment $attachment): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return app(TaskPolicy::class)->view($user, $attachment->task);
    }
}
