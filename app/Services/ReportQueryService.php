<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Models\ReassignmentRequest;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskSchedule;
use App\Models\User;
use App\Support\DateHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ReportQueryService
{
    public function buildTaskQuery(User $user, array $filters): Builder
    {
        $preset = $filters['preset'] ?? 'all';
        $dateField = ($preset === 'completed' && ($filters['dateField'] ?? 'created_at') === 'completed_at')
            ? 'completed_at'
            : 'created_at';

        $query = Task::query()
            ->visibleTo($user)
            ->with(['category', 'department', 'owner', 'resolver', 'completer', 'activeAssignments.user']);

        if ($preset === 'pending') {
            $query->whereIn('status', [TaskStatus::Open->value, TaskStatus::Assigned->value, TaskStatus::InProgress->value]);
        } elseif ($preset === 'resolved') {
            $query->where('status', TaskStatus::Resolved->value);
        } elseif ($preset === 'completed') {
            $query->where('status', TaskStatus::Completed->value);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['departmentId'])) {
            $query->where('department_id', (int) $filters['departmentId']);
        }

        if (! empty($filters['categoryId'])) {
            $query->where('category_id', (int) $filters['categoryId']);
        }

        if (! empty($filters['staffId'])) {
            $staffId = (int) $filters['staffId'];
            $query->whereHas('activeAssignments', fn ($q) => $q->where('user_id', $staffId));
        }

        if (! empty($filters['dateFrom'])) {
            $query->where($dateField, '>=', DateHelper::localStartOfDayUtc($filters['dateFrom']));
        }

        if (! empty($filters['dateTo'])) {
            $query->where($dateField, '<=', DateHelper::localEndOfDayUtc($filters['dateTo']));
        }

        return $query->orderByDesc($dateField)->orderByDesc('id');
    }

    public function buildStaffWiseQuery(User $user, array $filters): Builder
    {
        $query = TaskAssignment::query()
            ->select([
                'task_assignments.task_id',
                'task_assignments.user_id',
                DB::raw('MAX(CASE WHEN task_assignments.active_marker = 1 THEN 1 ELSE 0 END) as is_currently_active'),
                DB::raw('MIN(task_assignments.assigned_at) as first_assigned_at'),
                DB::raw('MAX(task_assignments.removed_at) as last_removed_at'),
            ])
            ->join('tasks', 'tasks.id', '=', 'task_assignments.task_id')
            ->with(['task.category', 'task.department', 'user'])
            ->groupBy('task_assignments.task_id', 'task_assignments.user_id');

        if (! $user->canAssignTasks()) {
            $query->where('task_assignments.user_id', $user->id);
        }

        if (! empty($filters['staffId'])) {
            $query->where('task_assignments.user_id', (int) $filters['staffId']);
        }
        if (! empty($filters['status'])) {
            $query->where('tasks.status', $filters['status']);
        }
        if (! empty($filters['departmentId'])) {
            $query->where('tasks.department_id', (int) $filters['departmentId']);
        }
        if (! empty($filters['categoryId'])) {
            $query->where('tasks.category_id', (int) $filters['categoryId']);
        }
        if (! empty($filters['dateFrom'])) {
            $query->where('tasks.created_at', '>=', DateHelper::localStartOfDayUtc($filters['dateFrom']));
        }
        if (! empty($filters['dateTo'])) {
            $query->where('tasks.created_at', '<=', DateHelper::localEndOfDayUtc($filters['dateTo']));
        }

        return $query->orderByDesc('task_assignments.task_id');
    }

    public function departmentSummary(User $user, array $filters)
    {
        return $this->applyTaskFiltersToBase(
            Task::query()->visibleTo($user),
            $filters
        )
            ->join('departments', 'departments.id', '=', 'tasks.department_id')
            ->select('departments.name as group_name', DB::raw('COUNT(DISTINCT tasks.id) as total_count'))
            ->groupBy('departments.id', 'departments.name')
            ->orderByDesc('total_count')
            ->get();
    }

    public function categorySummary(User $user, array $filters)
    {
        return $this->applyTaskFiltersToBase(
            Task::query()->visibleTo($user),
            $filters
        )
            ->join('task_categories', 'task_categories.id', '=', 'tasks.category_id')
            ->select('task_categories.name as group_name', DB::raw('COUNT(DISTINCT tasks.id) as total_count'))
            ->groupBy('task_categories.id', 'task_categories.name')
            ->orderByDesc('total_count')
            ->get();
    }

    public function buildScheduledQuery(User $user): Builder
    {
        return TaskSchedule::query()
            ->visibleTo($user)
            ->with(['category', 'department', 'owner'])
            ->withCount('generatedTasks')
            ->orderByDesc('created_at');
    }

    public function buildReassignmentQuery(User $user, array $filters): Builder
    {
        $query = ReassignmentRequest::query()
            ->with(['task.department', 'requester', 'decider'])
            ->when(! $user->isAdmin(), fn ($q) => $q->whereHas('task', fn ($t) => $t->where('assigned_by', $user->id)->orWhereNull('assigned_by')));

        if (! empty($filters['dateFrom'])) {
            $query->where('created_at', '>=', DateHelper::localStartOfDayUtc($filters['dateFrom']));
        }
        if (! empty($filters['dateTo'])) {
            $query->where('created_at', '<=', DateHelper::localEndOfDayUtc($filters['dateTo']));
        }

        return $query->orderByDesc('created_at');
    }

    public static function neutralizeCsvCell(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        if (preg_match('/^[\s\x00-\x1F]*[=+\-@]/u', $str) === 1 || in_array($str[0], ["\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    private function applyTaskFiltersToBase(Builder $query, array $filters): Builder
    {
        return $query
            ->when(! empty($filters['status']), fn ($q) => $q->where('tasks.status', $filters['status']))
            ->when(! empty($filters['departmentId']), fn ($q) => $q->where('tasks.department_id', (int) $filters['departmentId']))
            ->when(! empty($filters['categoryId']), fn ($q) => $q->where('tasks.category_id', (int) $filters['categoryId']))
            ->when(! empty($filters['dateFrom']), fn ($q) => $q->where('tasks.created_at', '>=', DateHelper::localStartOfDayUtc($filters['dateFrom'])))
            ->when(! empty($filters['dateTo']), fn ($q) => $q->where('tasks.created_at', '<=', DateHelper::localEndOfDayUtc($filters['dateTo'])));
    }
}
