<?php

namespace App\Livewire;

use App\Enums\ReassignmentStatus;
use App\Enums\ScheduleState;
use App\Enums\TaskStatus;
use App\Models\ReassignmentRequest;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskSchedule;
use App\Support\DateHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    public string $dateFrom = '';

    public string $dateTo = '';

    public function clearDates(): void
    {
        $this->reset(['dateFrom', 'dateTo']);
    }

    public function render()
    {
        $user = Auth::user();

        $baseQuery = Task::query()
            ->visibleTo($user)
            ->when($this->dateFrom !== '', fn ($q) => $q->where('created_at', '>=', DateHelper::localStartOfDayUtc($this->dateFrom)))
            ->when($this->dateTo !== '', fn ($q) => $q->where('created_at', '<=', DateHelper::localEndOfDayUtc($this->dateTo)));

        $countsByStatus = (clone $baseQuery)
            ->select('status', DB::raw('COUNT(DISTINCT id) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $counts = [
            'total' => array_sum($countsByStatus),
            'open' => (int) ($countsByStatus[TaskStatus::Open->value] ?? 0),
            'assigned' => (int) ($countsByStatus[TaskStatus::Assigned->value] ?? 0),
            'in_progress' => (int) ($countsByStatus[TaskStatus::InProgress->value] ?? 0),
            'resolved' => (int) ($countsByStatus[TaskStatus::Resolved->value] ?? 0),
            'completed' => (int) ($countsByStatus[TaskStatus::Completed->value] ?? 0),
            'cancelled' => (int) ($countsByStatus[TaskStatus::Cancelled->value] ?? 0),
        ];

        $myAssignedTasks = Task::query()
            ->whereHas('activeAssignments', fn ($q) => $q->where('user_id', $user->id))
            ->whereNotIn('status', [TaskStatus::Completed->value, TaskStatus::Cancelled->value])
            ->with(['department', 'category'])
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get();

        $recentActivities = TaskActivity::query()
            ->whereHas('task', fn ($q) => $q->visibleTo($user))
            ->with(['task:id,task_no,title', 'actor:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $queueCount = Task::query()
            ->where('status', TaskStatus::Open->value)
            ->doesntHave('activeAssignments')
            ->count();

        $awaitingVerification = collect();
        $pendingReassignments = collect();
        $upcomingSchedules = collect();
        $myCreatedTasks = collect();

        if ($user->canAssignTasks()) {
            $awaitingVerification = Task::query()
                ->where('status', TaskStatus::Resolved->value)
                ->when(! $user->isAdmin(), fn ($q) => $q->where(fn ($sub) => $sub->where('assigned_by', $user->id)->orWhereNull('assigned_by')))
                ->with(['department', 'resolver'])
                ->orderBy('resolved_at')
                ->limit(4)
                ->get();

            $pendingReassignments = ReassignmentRequest::query()
                ->where('status', ReassignmentStatus::Pending->value)
                ->when(! $user->isAdmin(), fn ($q) => $q->whereHas('task', fn ($t) => $t->where('assigned_by', $user->id)->orWhereNull('assigned_by')))
                ->with(['task', 'requester'])
                ->orderBy('created_at')
                ->limit(4)
                ->get();

            $upcomingSchedules = TaskSchedule::query()
                ->visibleTo($user)
                ->where('state', ScheduleState::Enabled->value)
                ->whereNotNull('next_run_at')
                ->orderBy('next_run_at')
                ->limit(4)
                ->get();
        } elseif ($user->isReceptionist()) {
            $myCreatedTasks = Task::query()
                ->where('created_by', $user->id)
                ->with(['department', 'category'])
                ->orderByDesc('created_at')
                ->limit(5)
                ->get();
        }

        return view('livewire.dashboard', [
            'user' => $user,
            'counts' => $counts,
            'queueCount' => $queueCount,
            'myAssignedTasks' => $myAssignedTasks,
            'myCreatedTasks' => $myCreatedTasks,
            'recentActivities' => $recentActivities,
            'awaitingVerification' => $awaitingVerification,
            'pendingReassignments' => $pendingReassignments,
            'upcomingSchedules' => $upcomingSchedules,
        ]);
    }
}
