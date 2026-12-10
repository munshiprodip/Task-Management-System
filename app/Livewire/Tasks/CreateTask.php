<?php

namespace App\Livewire\Tasks;

use App\Enums\RequestSource;
use App\Models\Department;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\SettingService;
use App\Services\TaskService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('Create Task')]
class CreateTask extends Component
{
    use WithFileUploads;

    public string $creation_token = '';

    public ?int $category_id = null;

    public ?int $department_id = null;

    public string $requester_name = '';

    public string $requester_contact = '';

    public string $request_source = 'phone';

    public string $title = '';

    public string $description = '';

    public array $staff_ids = [];

    public string $staffSearch = '';

    public array $photos = [];

    public function mount(): void
    {
        $this->authorize('create', Task::class);
        $this->creation_token = Str::uuid()->toString();
        $this->applyDefaultCategory();
    }

    private function applyDefaultCategory(): void
    {
        $defaultCategoryId = TaskCategory::query()
            ->active()
            ->whereRaw('LOWER(name) = ?', ['user support'])
            ->value('id');

        $this->category_id = $defaultCategoryId ? (int) $defaultCategoryId : null;
    }

    public function toggleStaff(int $userId): void
    {
        if (in_array($userId, $this->staff_ids, true)) {
            $this->staff_ids = array_values(array_diff($this->staff_ids, [$userId]));
        } else {
            $this->staff_ids[] = $userId;
        }
    }

    public function submit(TaskService $taskService, SettingService $settings): mixed
    {
        $maxMb = (int) $settings->get('upload_max_mb', config('tms.default_upload_max_mb', 5));
        $maxFiles = (int) config('tms.max_attachments_per_upload', 5);

        $validated = $this->validate([
            'category_id' => ['required', 'integer', Rule::exists('task_categories', 'id')->where('is_active', true)],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'requester_name' => ['nullable', 'string', 'max:150'],
            'requester_contact' => ['nullable', 'string', 'max:50'],
            'request_source' => ['required', Rule::in(array_column(RequestSource::cases(), 'value'))],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'staff_ids' => ['array'],
            'staff_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'photos' => ['array', "max:{$maxFiles}"],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.($maxMb * 1024)],
        ]);

        if (! Auth::user()->canAssignTasks() && count($this->staff_ids) > 0) {
            throw new AuthorizationException('You are not authorized to assign users to tasks.');
        }

        try {
            $task = $taskService->createTask(
                $validated,
                Auth::user(),
                $this->photos,
                $this->creation_token
            );

            session()->flash('status', "Task {$task->task_no} created ({$task->status->label()}).");

            return $this->redirectRoute('tasks.show', $task);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            return null;
        }
    }

    public function render(SettingService $settings)
    {
        $staffQuery = User::query()
            ->active()
            ->orderBy('name');

        if (trim($this->staffSearch) !== '') {
            $term = '%'.trim($this->staffSearch).'%';
            $staffQuery->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term));
        }

        return view('livewire.tasks.create-task', [
            'categories' => TaskCategory::query()->active()->orderBy('name')->get(),
            'departments' => Department::query()->active()->orderBy('name')->get(),
            'staffList' => $staffQuery->get(),
            'sources' => RequestSource::cases(),
            'uploadMaxMb' => (int) $settings->get('upload_max_mb', 10),
            'canAssignTasks' => Auth::user()->canAssignTasks(),
        ]);
    }
}
