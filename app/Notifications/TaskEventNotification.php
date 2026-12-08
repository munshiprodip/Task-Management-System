<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class TaskEventNotification extends Notification
{
    public function __construct(
        public readonly string $eventType,
        public readonly string $message,
        public readonly ?int $taskId = null,
        public readonly ?string $taskNo = null,
        public readonly ?int $scheduleId = null,
        public readonly ?string $actionKey = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'event_type' => $this->eventType,
            'message' => $this->message,
            'task_id' => $this->taskId,
            'task_no' => $this->taskNo,
            'schedule_id' => $this->scheduleId,
            'action_key' => $this->actionKey,
        ];
    }
}
