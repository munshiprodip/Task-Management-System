<?php

namespace App\Livewire\Tasks;

use App\Enums\RequestSource;
use App\Enums\Role;
use App\Models\Department;
use App\Models\ReassignmentRequest;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\ReassignmentService;
use App\Services\SettingService;
use App\Services\TaskService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('Task Detail')]
class TaskDetail extends Component
{
    use WithFileUploads;

    public int $taskId;

    public int $lockVersion = 0;

    // Comment & Photos
    public string $commentBody = '';

    public array $resolvePhotos = [];

    public array $photos = [];

    // Workflow modals/inputs
    public string $resolveNote = '';

    public string $verificationNote = '';

    public string $returnReason = '';

    public array $returnReplacementIds = [];

    public string $reopenReason = '';

    public array $reopenReplacementIds = [];

    public string $cancelReason = '';

    public string $reassignmentReason = '';

    // Edit details modal
    public bool $showEditModal = false;

    public int $editCategoryId = 0;

    public int $editDepartmentId = 0;

    public string $editRequesterName = '';

    public string $editRequesterContact = '';

    public string $editRequestSource = 'phone';

    public string $editTitle = '';

    public string $editDescription = '';

    // Manage staff modal
    public bool $showStaffModal = false;

    public array $selectedStaffIds = [];

    // Transfer ownership modal
    public bool $showTransferModal = false;

    public ?int $newOwnerId = null;

    public string $transferReason = '';

    // Reassignment decision modal
    public ?int $decidingRequestId = null;

    public array $approveReplacementIds = [];

    public string $decisionNote = '';

    public function mount(Task $task): void
    {
        $this->authorize('view', $task);
        $this->taskId = $task->id;
        $this->lockVersion = $task->lock_version;
    }

    public function startWork(TaskService $taskService): void
    {
        $task = $this->loadTask();
        try {
            $updated = $taskService->startWork($task, $this->lockVersion, Auth::user());
            $this->lockVersion = $updated->lock_version;
            session()->flash('status', 'Task marked In Progress.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function resolveTask(TaskService $taskService, SettingService $settings): void
    {
        $maxMb = (int) $settings->get('upload_max_mb', config('tms.default_upload_max_mb', 10));
        $maxFiles = (int) config('tms.max_attachments_per_upload', 5);

        $this->validate([
            'resolveNote' => ['required', 'string', 'max:10000'],
            'resolvePhotos' => ['array', "max:{$maxFiles}"],
            'resolvePhotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.($maxMb * 1024)],
        ]);
        $task = $this->loadTask();

        try {
            $updated = $taskService->resolveTask($task, $this->resolveNote, $this->lockVersion, Auth::user());
            if (count($this->resolvePhotos) > 0) {
                $taskService->addCommentAndAttachments($updated, null, $this->resolvePhotos, Auth::user());
            }
            $this->lockVersion = $updated->lock_version;
            $this->resolveNote = '';
            $this->resolvePhotos = [];
            $this->dispatch('tms-photos-reset', prop: 'resolvePhotos');
            session()->flash('status', 'Task marked Resolved and owner notified.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function completeTask(TaskService $taskService): void
    {
        $this->validate(['verificationNote' => ['nullable', 'string', 'max:10000']]);
        $task = $this->loadTask();

        try {
            $updated = $taskService->completeTask($task, $this->verificationNote, $this->lockVersion, Auth::user());
            $this->lockVersion = $updated->lock_version;
            $this->verificationNote = '';
            session()->flash('status', 'Task verified and completed.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function returnToWork(TaskService $taskService): void
    {
        $this->validate(['returnReason' => ['required', 'string', 'max:10000']]);
        $task = $this->loadTask();

        try {
            $updated = $taskService->returnToWork($task, $this->returnReason, $this->returnReplacementIds, $this->lockVersion, Auth::user());
            $this->lockVersion = $updated->lock_version;
            $this->reset(['returnReason', 'returnReplacementIds']);
            session()->flash('status', 'Task returned to In Progress.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function reopenTask(TaskService $taskService): void
    {
        $this->validate(['reopenReason' => ['required', 'string', 'max:10000']]);
        $task = $this->loadTask();

        try {
            $updated = $taskService->reopenTask($task, $this->reopenReason, $this->reopenReplacementIds, $this->lockVersion, Auth::user());
            $this->lockVersion = $updated->lock_version;
            $this->reset(['reopenReason', 'reopenReplacementIds']);
            session()->flash('status', 'Task reopened to In Progress.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function cancelTask(TaskService $taskService): void
    {
        $this->validate(['cancelReason' => ['required', 'string', 'max:10000']]);
        $task = $this->loadTask();

        try {
            $updated = $taskService->cancelTask($task, $this->cancelReason, $this->lockVersion, Auth::user());
            $this->lockVersion = $updated->lock_version;
            $this->cancelReason = '';
            session()->flash('status', 'Task cancelled.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function openEditModal(): void
    {
        $task = $this->loadTask();
        $this->authorize('update', $task);
        $this->resetValidation();
        $this->editCategoryId = $task->category_id;
        $this->editDepartmentId = $task->department_id;
        $this->editRequesterName = (string) ($task->requester_name ?? '');
        $this->editRequesterContact = (string) ($task->requester_contact ?? '');
        $this->editRequestSource = $task->request_source->value;
        $this->editTitle = $task->title;
        $this->editDescription = (string) ($task->description ?? '');
        $this->showEditModal = true;
    }

    public function saveEdit(TaskService $taskService): void
    {
        $validated = $this->validate([
            'editCategoryId' => ['required', 'integer'],
            'editDepartmentId' => ['required', 'integer'],
            'editRequesterName' => ['nullable', 'string', 'max:150'],
            'editRequesterContact' => ['nullable', 'string', 'max:50'],
            'editRequestSource' => ['required', Rule::in(array_column(RequestSource::cases(), 'value'))],
            'editTitle' => ['required', 'string', 'max:200'],
            'editDescription' => ['nullable', 'string', 'max:10000'],
        ]);

        $task = $this->loadTask();

        try {
            $updated = $taskService->updateDetails($task, [
                'category_id' => $validated['editCategoryId'],
                'department_id' => $validated['editDepartmentId'],
                'requester_name' => $validated['editRequesterName'],
                'requester_contact' => $validated['editRequesterContact'],
                'request_source' => $validated['editRequestSource'],
                'title' => $validated['editTitle'],
                'description' => $validated['editDescription'],
            ], $this->lockVersion, Auth::user());

            $this->lockVersion = $updated->lock_version;
            $this->showEditModal = false;
            session()->flash('status', 'Task details updated.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function openStaffModal(): void
    {
        $task = $this->loadTask();
        $this->authorize('manageAssignments', $task);
        $this->selectedStaffIds = $task->activeAssignments()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $this->showStaffModal = true;
    }

    public function saveStaff(TaskService $taskService): void
    {
        $task = $this->loadTask();
        try {
            $updated = $taskService->syncAssignments($task, $this->selectedStaffIds, $this->lockVersion, Auth::user());
            $this->lockVersion = $updated->lock_version;
            $this->showStaffModal = false;
            session()->flash('status', 'Task assignments updated.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function openTransferModal(): void
    {
        $task = $this->loadTask();
        $this->authorize('transferOwnership', $task);
        $this->newOwnerId = $task->assigned_by;
        $this->transferReason = '';
        $this->showTransferModal = true;
    }

    public function saveTransfer(TaskService $taskService): void
    {
        $this->validate([
            'newOwnerId' => ['required', 'integer', 'exists:users,id'],
            'transferReason' => ['required', 'string', 'max:2000'],
        ]);

        $task = $this->loadTask();
        $newOwner = User::findOrFail($this->newOwnerId);

        try {
            $updated = $taskService->transferOwnership($task, $newOwner, $this->transferReason, $this->lockVersion, Auth::user());
            $this->lockVersion = $updated->lock_version;
            $this->showTransferModal = false;
            session()->flash('status', 'Task ownership transferred.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function submitComment(TaskService $taskService, SettingService $settings): void
    {
        $maxMb = (int) $settings->get('upload_max_mb', config('tms.default_upload_max_mb', 5));
        $maxFiles = (int) config('tms.max_attachments_per_upload', 5);

        $this->validate([
            'commentBody' => ['nullable', 'string', 'max:10000'],
            'photos' => ['array', "max:{$maxFiles}"],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.($maxMb * 1024)],
        ]);

        $task = $this->loadTask();

        try {
            $taskService->addCommentAndAttachments($task, $this->commentBody, $this->photos, Auth::user());
            $this->reset(['commentBody', 'photos']);
            $this->dispatch('tms-photos-reset', prop: 'photos');
            session()->flash('status', 'Update posted.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function submitReassignmentRequest(ReassignmentService $reassignmentService): void
    {
        $this->validate([
            'reassignmentReason' => ['required', 'string', 'max:2000'],
        ]);

        $task = $this->loadTask();

        try {
            $reassignmentService->requestReassignment($task, $this->reassignmentReason, Auth::user());
            $this->reassignmentReason = '';
            session()->flash('status', 'Reassignment request submitted.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function openDecision(int $requestId): void
    {
        $this->decidingRequestId = $requestId;
        $this->approveReplacementIds = [];
        $this->decisionNote = '';
    }

    public function approveReassignment(ReassignmentService $reassignmentService): void
    {
        $request = ReassignmentRequest::findOrFail($this->decidingRequestId);
        try {
            $reassignmentService->approve($request, $this->approveReplacementIds, $this->decisionNote, Auth::user());
            $this->decidingRequestId = null;
            $this->lockVersion = $this->loadTask()->lock_version;
            session()->flash('status', 'Reassignment approved.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function rejectReassignment(ReassignmentService $reassignmentService): void
    {
        $request = ReassignmentRequest::findOrFail($this->decidingRequestId);
        try {
            $reassignmentService->reject($request, $this->decisionNote, Auth::user());
            $this->decidingRequestId = null;
            session()->flash('status', 'Reassignment request declined.');
        } catch (ValidationException $e) {
            $this->flashValidationError($e);
        }
    }

    public function refreshTaskState(): void
    {
        $task = $this->loadTask();
        $this->lockVersion = $task->lock_version;
        session()->flash('status', 'Task refreshed.');
    }

    private function loadTask(): Task
    {
        $task = Task::query()
            ->with([
                'category', 'department', 'creator', 'owner', 'resolver', 'completer', 'schedule',
                'activeAssignments.user', 'assignments.user', 'assignments.assignedBy', 'assignments.removedBy',
                'comments.user', 'attachments.uploader', 'activities.actor',
                'reassignmentRequests.requester', 'reassignmentRequests.decider',
            ])
            ->findOrFail($this->taskId);

        $this->authorize('view', $task);

        return $task;
    }

    private function flashValidationError(ValidationException $e): void
    {
        session()->flash('error', collect($e->errors())->flatten()->first());
    }

    public function render(SettingService $settings)
    {
        $task = $this->loadTask();
        $user = Auth::user();

        $commentsById = $task->comments->keyBy('id');
        $attachmentsById = $task->attachments->keyBy('id');

        return view('livewire.tasks.task-detail', [
            'task' => $task,
            'user' => $user,
            'commentsById' => $commentsById,
            'attachmentsById' => $attachmentsById,
            'activeStaff' => User::query()->active()->orderBy('name')->get(),
            'eligibleOwners' => User::query()->active()->whereIn('role', [Role::Admin->value, Role::Assigner->value])->orderBy('name')->get(),
            'categories' => TaskCategory::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $task->category_id))->orderBy('name')->get(),
            'departments' => Department::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $task->department_id))->orderBy('name')->get(),
            'sources' => RequestSource::cases(),
            'uploadMaxMb' => (int) $settings->get('upload_max_mb', 5),
            'hasPendingMyReassignment' => $task->pendingReassignments->where('requested_by', $user->id)->isNotEmpty(),
        ]);
    }
}
