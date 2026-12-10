<?php

namespace App\Livewire\Tasks;

use App\Enums\RequestSource;
use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\User;
use App\Support\DateHelper;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('All Tasks')]
class TaskList extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $departmentId = '';

    #[Url(except: '')]
    public string $categoryId = '';

    #[Url(except: '')]
    public string $staffId = '';

    #[Url(except: '')]
    public string $source = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    public function mount(): void
    {
        if (! Auth::user()->canCreateTasks()) {
            abort(403);
        }
    }

    public function updated($property): void
    {
        if ($property !== 'page') {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status', 'departmentId', 'categoryId', 'staffId', 'source', 'dateFrom', 'dateTo']);
        $this->resetPage();
    }

    public function render()
    {
        $user = Auth::user();

        $query = Task::query()
            ->visibleTo($user)
            ->when($user->isReceptionist(), fn ($q) => $q->where('created_by', $user->id))
            ->with(['category', 'department', 'owner', 'activeAssignments.user'])
            ->when($this->search !== '', function ($q) {
                $term = '%'.trim($this->search).'%';
                $q->where(fn ($sub) => $sub
                    ->where('task_no', 'like', $term)
                    ->orWhere('title', 'like', $term)
                    ->orWhere('requester_name', 'like', $term));
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->departmentId !== '', fn ($q) => $q->where('department_id', (int) $this->departmentId))
            ->when($this->categoryId !== '', fn ($q) => $q->where('category_id', (int) $this->categoryId))
            ->when($this->source !== '', fn ($q) => $q->where('request_source', $this->source))
            ->when($this->staffId !== '', function ($q) {
                $q->whereHas('activeAssignments', fn ($sub) => $sub->where('user_id', (int) $this->staffId));
            })
            ->when($this->dateFrom !== '', fn ($q) => $q->where('created_at', '>=', DateHelper::localStartOfDayUtc($this->dateFrom)))
            ->when($this->dateTo !== '', fn ($q) => $q->where('created_at', '<=', DateHelper::localEndOfDayUtc($this->dateTo)))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return view('livewire.tasks.task-list', [
            'tasks' => $query->paginate(20),
            'statuses' => TaskStatus::cases(),
            'sources' => RequestSource::cases(),
            'departments' => Department::query()->orderBy('name')->get(),
            'categories' => TaskCategory::query()->orderBy('name')->get(),
            'staffMembers' => User::query()->orderBy('name')->get(),
        ])->layoutData([
            'title' => $user->isReceptionist() ? 'My Created Tasks' : 'All Tasks',
        ]);
    }
}
