<?php

namespace App\Livewire\MyTasks;

use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('My Tasks')]
class MyTaskList extends Component
{
    use WithPagination;

    #[Url(except: 'active')]
    public string $tab = 'active';

    public string $search = '';

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['active', 'history'], true) ? $tab : 'active';
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $statuses = $this->tab === 'history'
            ? [TaskStatus::Completed->value, TaskStatus::Cancelled->value]
            : [TaskStatus::Assigned->value, TaskStatus::InProgress->value, TaskStatus::Resolved->value];

        $tasks = Task::query()
            ->whereHas('activeAssignments', fn ($q) => $q->where('user_id', Auth::id()))
            ->whereIn('status', $statuses)
            ->with(['category', 'department', 'activeAssignments.user'])
            ->when($this->search !== '', function ($q) {
                $term = '%'.trim($this->search).'%';
                $q->where(fn ($sub) => $sub->where('task_no', 'like', $term)->orWhere('title', 'like', $term));
            })
            ->orderByDesc('updated_at')
            ->paginate(15);

        return view('livewire.my-tasks.my-task-list', [
            'tasks' => $tasks,
        ]);
    }
}
