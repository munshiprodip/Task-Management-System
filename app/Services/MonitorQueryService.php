<?php

namespace App\Services;

use App\Enums\ReassignmentStatus;
use App\Enums\Role;
use App\Enums\ScheduleState;
use App\Enums\TaskStatus;
use App\Models\ReassignmentRequest;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskSchedule;
use App\Models\User;
use App\Support\DateHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MonitorQueryService
{
    public function __construct(
        private readonly SettingService $settings
    ) {}

    public function snapshot(): array
    {
        $allSettings = $this->settings->all();
        $nowUtc = CarbonImmutable::now('UTC');
        $localNow = DateHelper::toLocal($nowUtc);
        $todayStartUtc = $localNow->startOfDay()->setTimezone('UTC');
        $todayEndUtc = $localNow->endOfDay()->setTimezone('UTC');

        $statusCounts = Task::query()
            ->whereIn('status', [
                TaskStatus::Open->value,
                TaskStatus::Assigned->value,
                TaskStatus::InProgress->value,
                TaskStatus::Resolved->value,
            ])
            ->select('status', DB::raw('COUNT(DISTINCT id) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $completedToday = Task::query()
            ->where('status', TaskStatus::Completed->value)
            ->whereBetween('completed_at', [$todayStartUtc, $todayEndUtc])
            ->count();

        $queueCount = Task::query()
            ->where('status', TaskStatus::Open->value)
            ->doesntHave('activeAssignments')
            ->count();

        $pendingReassignments = ReassignmentRequest::query()
            ->where('status', ReassignmentStatus::Pending->value)
            ->count();

        $activeTasks = [];
        if ($allSettings['monitor_show_active_tasks']) {
            $activeTasks = Task::query()
                ->whereIn('status', [TaskStatus::Assigned->value, TaskStatus::InProgress->value])
                ->with(['department:id,name', 'activeAssignments.user:id,name'])
                ->orderByRaw("CASE WHEN status = 'in_progress' THEN 0 ELSE 1 END")
                ->orderByDesc('updated_at')
                ->limit(40)
                ->get(['id', 'task_no', 'title', 'department_id', 'status', 'updated_at'])
                ->map(fn (Task $t) => [
                    'id' => $t->id,
                    'task_no' => $t->task_no,
                    'title' => $t->title,
                    'department' => $t->department?->name ?? '—',
                    'status' => $t->status->value,
                    'status_label' => $t->status->label(),
                    'assignees' => $t->activeAssignments->map(fn ($a) => $a->user?->name)->filter()->values()->all(),
                ])
                ->all();
        }

        $queueTasks = [];
        if ($allSettings['monitor_show_queue']) {
            $queueTasks = Task::query()
                ->where('status', TaskStatus::Open->value)
                ->doesntHave('activeAssignments')
                ->with(['department:id,name', 'category:id,name'])
                ->orderBy('created_at')
                ->limit(30)
                ->get(['id', 'task_no', 'title', 'department_id', 'category_id', 'created_at'])
                ->map(fn (Task $t) => [
                    'id' => $t->id,
                    'task_no' => $t->task_no,
                    'title' => $t->title,
                    'department' => $t->department?->name ?? '—',
                    'category' => $t->category?->name ?? '—',
                ])
                ->all();
        }

        $workload = [];
        if ($allSettings['monitor_show_workload']) {
            $workload = User::query()
                ->where('users.is_active', true)
                ->leftJoin('task_assignments as ta', function ($join) {
                    $join->on('ta.user_id', '=', 'users.id')
                        ->where('ta.active_marker', '=', 1);
                })
                ->leftJoin('tasks as t', function ($join) {
                    $join->on('t.id', '=', 'ta.task_id')
                        ->whereIn('t.status', [TaskStatus::Assigned->value, TaskStatus::InProgress->value]);
                })
                ->select([
                    'users.id',
                    'users.name',
                    'users.role',
                    DB::raw("COUNT(DISTINCT CASE WHEN t.status = 'assigned' THEN t.id END) as assigned_count"),
                    DB::raw("COUNT(DISTINCT CASE WHEN t.status = 'in_progress' THEN t.id END) as in_progress_count"),
                    DB::raw('COUNT(DISTINCT t.id) as total_active'),
                ])
                ->groupBy('users.id', 'users.name', 'users.role')
                ->orderByDesc('total_active')
                ->orderBy('users.name')
                ->limit(40)
                ->get()
                ->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'role' => $row->role instanceof Role ? $row->role->shortLabel() : ucfirst((string) $row->role),
                    'assigned' => (int) $row->assigned_count,
                    'in_progress' => (int) $row->in_progress_count,
                    'total' => (int) $row->total_active,
                ])
                ->all();
        }

        $resolvedTasks = [];
        if ($allSettings['monitor_show_resolved']) {
            $resolvedTasks = Task::query()
                ->where('status', TaskStatus::Resolved->value)
                ->with(['resolver:id,name', 'owner:id,name'])
                ->orderBy('resolved_at')
                ->limit(18)
                ->get(['id', 'task_no', 'title', 'resolved_by', 'assigned_by', 'resolved_at'])
                ->map(fn (Task $t) => [
                    'id' => $t->id,
                    'task_no' => $t->task_no,
                    'title' => $t->title,
                    'resolved_by' => $t->resolver?->name ?? '—',
                    'owner' => $t->owner?->name ?? 'Awaiting Assigner',
                ])
                ->all();
        }

        $upcomingSchedules = [];
        if ($allSettings['monitor_show_schedules']) {
            $upcomingSchedules = TaskSchedule::query()
                ->where('state', ScheduleState::Enabled->value)
                ->whereNotNull('next_run_at')
                ->with(['assignments.user:id,name'])
                ->orderBy('next_run_at')
                ->limit(12)
                ->get(['id', 'title', 'frequency', 'next_run_at'])
                ->map(function (TaskSchedule $s) {
                    $localRun = DateHelper::toLocal($s->next_run_at);
                    $assignees = $s->assignments->map(fn ($a) => $a->user?->name)->filter()->values()->all();

                    return [
                        'id' => $s->id,
                        'title' => $s->title,
                        'date' => $localRun ? $localRun->format('d M Y') : '—',
                        'day' => $localRun ? $localRun->format('D') : '',
                        'time' => $localRun ? $localRun->format('h:i A') : '—',
                        'next_run_iso' => $localRun ? $localRun->toIso8601String() : null,
                        'frequency' => $s->frequency->label(),
                        'assignees' => count($assignees) > 0 ? $assignees : ['Task Queue'],
                    ];
                })
                ->all();
        }

        $recentActivity = [];
        if ($allSettings['monitor_show_activity']) {
            $recentActivity = TaskActivity::query()
                ->whereIn('event_type', [
                    'created',
                    'assignment_added',
                    'task_claimed',
                    'started',
                    'resolved',
                    'completed',
                    'reassignment_requested',
                    'schedule_generated',
                ])
                ->with(['task:id,task_no', 'actor:id,name'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(12)
                ->get(['id', 'task_id', 'actor_id', 'event_type', 'metadata', 'created_at'])
                ->map(fn (TaskActivity $a) => [
                    'id' => $a->id,
                    'event_type' => $a->event_type,
                    'task_no' => $a->task?->task_no ?? '—',
                    'actor' => $a->actor?->name ?? 'Scheduler',
                    'summary' => $this->sanitizeEventSummary($a->event_type),
                    'time' => DateHelper::formatLocal($a->created_at, 'h:i A'),
                ])
                ->all();
        }

        return [
            'generated_at_iso' => $localNow->toIso8601String(),
            'generated_at_label' => $localNow->format('h:i:s A'),
            'date_label' => $localNow->format('d M Y'),
            'day_label' => $localNow->format('l'),
            'summary' => [
                'open' => $queueCount,
                'assigned' => (int) ($statusCounts[TaskStatus::Assigned->value] ?? 0),
                'in_progress' => (int) ($statusCounts[TaskStatus::InProgress->value] ?? 0),
                'resolved' => (int) ($statusCounts[TaskStatus::Resolved->value] ?? 0),
                'completed_today' => $completedToday,
                'pending_reassignments' => $pendingReassignments,
            ],
            'active_tasks' => $activeTasks,
            'queue_tasks' => $queueTasks,
            'workload' => $workload,
            'resolved_tasks' => $resolvedTasks,
            'upcoming_schedules' => $upcomingSchedules,
            'recent_activity' => $recentActivity,
        ];
    }

    private function sanitizeEventSummary(string $eventType): string
    {
        return match ($eventType) {
            'created' => 'New task created',
            'assignment_added' => 'Task assigned',
            'task_claimed' => 'Picked from queue',
            'started' => 'Work started',
            'resolved' => 'Task resolved',
            'completed' => 'Task completed',
            'reassignment_requested' => 'Reassignment requested',
            'schedule_generated' => 'Scheduled task generated',
            default => str_replace('_', ' ', $eventType),
        };
    }
}
