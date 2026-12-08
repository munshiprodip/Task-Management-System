<?php

namespace App\Livewire\TaskQueue;

use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Services\TaskService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Task Queue')]
class TaskQueue extends Component
{
    use WithPagination;

    public string $search = '';

    public string $departmentId = '';

    public string $categoryId = '';

    public function updated($property): void
    {
        if ($property !== 'page') {
            $this->resetPage();
        }
    }

    public function pickTask(int $taskId, TaskService $taskService): mixed
    {
        $task = Task::find($taskId);

        if (! $task) {
            session()->flash('error', 'This task is no longer available in the queue.');

            return null;
        }

        try {
            $claimed = $taskService->claimTask($task, Auth::user());
            session()->flash('status', "Task {$claimed->task_no} picked and assigned to you.");

            return $this->redirectRoute('tasks.show', $claimed);
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());

            return null;
        }
    }

    public function render()
    {
        $tasks = Task::query()
            ->select(['id', 'task_no', 'title', 'category_id', 'department_id', 'status', 'created_at'])
            ->where('status', TaskStatus::Open->value)
            ->doesntHave('activeAssignments')
            ->with(['category:id,name', 'department:id,name'])
            ->when($this->search !== '', function ($q) {
                $term = '%'.trim($this->search).'%';
                $q->where(fn ($sub) => $sub->where('task_no', 'like', $term)->orWhere('title', 'like', $term));
            })
            ->when($this->departmentId !== '', fn ($q) => $q->where('department_id', (int) $this->departmentId))
            ->when($this->categoryId !== '', fn ($q) => $q->where('category_id', (int) $this->categoryId))
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(15);

        return view('livewire.task-queue.task-queue', [
            'tasks' => $tasks,
            'departments' => Department::query()->active()->orderBy('name')->get(['id', 'name']),
            'categories' => TaskCategory::query()->active()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
