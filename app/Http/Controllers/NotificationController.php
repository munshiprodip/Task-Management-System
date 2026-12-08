<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function open(Request $request, string $id): RedirectResponse
    {
        $user = $request->user();
        $notification = $user->notifications()->where('id', $id)->firstOrFail();

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        $data = $notification->data ?? [];

        if (! empty($data['task_id'])) {
            $task = Task::find($data['task_id']);
            if (! $task || $user->cannot('view', $task)) {
                return redirect()->route('notifications.index')
                    ->with('warning', 'You no longer have access to that task.');
            }

            return redirect()->route('tasks.show', $task);
        }

        if (! empty($data['schedule_id'])) {
            $schedule = TaskSchedule::find($data['schedule_id']);
            if (! $schedule || $user->cannot('view', $schedule)) {
                return redirect()->route('notifications.index')
                    ->with('warning', 'You no longer have access to that schedule.');
            }

            return redirect()->route('schedules.index');
        }

        return redirect()->route('notifications.index');
    }
}
