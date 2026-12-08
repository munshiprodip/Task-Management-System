<?php

namespace App\Livewire\Schedules;

use App\Enums\Role;
use App\Enums\ScheduleFrequency;
use App\Enums\ScheduleState;
use App\Models\Department;
use App\Models\TaskCategory;
use App\Models\TaskSchedule;
use App\Models\User;
use App\Services\ScheduleService;
use App\Support\DateHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Scheduled Tasks')]
class ScheduleManager extends Component
{
    use WithPagination;

    public string $stateFilter = '';

    // Form modal
    public bool $showFormModal = false;

    public ?int $editingId = null;

    public int $lockVersion = 0;

    public ?int $category_id = null;

    public ?int $department_id = null;

    public string $title = '';

    public string $description = '';

    public string $frequency = 'once';

    public string $first_run_local = '';

    public string $end_date = '';

    public array $staff_ids = [];

    // Detail / History modal
    public ?int $viewingId = null;

    // Transfer owner modal
    public ?int $transferringId = null;

    public ?int $newOwnerId = null;

    public string $transferReason = '';

    public function mount(): void
    {
        if (! Auth::user()->canAssignTasks()) {
            abort(403);
        }
    }

    public function openCreate(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->lockVersion = 0;
        $defaultCategory = TaskCategory::query()->active()->where('name', 'Scheduled Task')->first();
        $this->category_id = $defaultCategory?->id;
        $this->department_id = null;
        $this->title = '';
        $this->description = '';
        $this->frequency = ScheduleFrequency::Once->value;
        $this->first_run_local = CarbonImmutable::now(DateHelper::displayTimezone())->addHour()->startOfHour()->format('Y-m-d\TH:i');
        $this->end_date = '';
        $this->staff_ids = [];
        $this->showFormModal = true;
    }

    public function openEdit(int $id): void
    {
        $this->resetValidation();
        $schedule = TaskSchedule::with('assignments')->findOrFail($id);
        $this->authorize('update', $schedule);

        $this->editingId = $schedule->id;
        $this->lockVersion = $schedule->lock_version;
        $this->category_id = $schedule->category_id;
        $this->department_id = $schedule->department_id;
        $this->title = $schedule->title;
        $this->description = $schedule->description;
        $this->frequency = $schedule->frequency->value;
        $this->first_run_local = DateHelper::toLocal($schedule->first_run_at)->format('Y-m-d\TH:i');
        $this->end_date = $schedule->end_date ? $schedule->end_date->format('Y-m-d') : '';
        $this->staff_ids = $schedule->assignments->pluck('user_id')->map(fn ($uid) => (int) $uid)->all();
        $this->showFormModal = true;
    }

    public function cloneSchedule(int $id): void
    {
        $this->openEdit($id);
        $this->editingId = null;
        $this->lockVersion = 0;
        $this->first_run_local = CarbonImmutable::now(DateHelper::displayTimezone())->addHour()->startOfHour()->format('Y-m-d\TH:i');
    }

    public function save(ScheduleService $service): void
    {
        $validated = $this->validate([
            'category_id' => ['required', 'integer'],
            'department_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:10000'],
            'frequency' => ['required', Rule::in(array_column(ScheduleFrequency::cases(), 'value'))],
            'first_run_local' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'staff_ids' => ['required', 'array', 'min:1'],
            'staff_ids.*' => ['integer'],
        ]);

        try {
            if ($this->editingId) {
                $schedule = TaskSchedule::findOrFail($this->editingId);
                $service->updateSchedule($schedule, $validated, $this->lockVersion, Auth::user());
                session()->flash('status', 'Schedule updated.');
            } else {
                $service->createSchedule($validated, Auth::user());
                session()->flash('status', 'Schedule created.');
            }
            $this->showFormModal = false;
        } catch (ValidationException $e) {
            $this->addError('form', collect($e->errors())->flatten()->first());
        }
    }

    public function pause(int $id, ScheduleService $service): void
    {
        try {
            $service->pause(TaskSchedule::findOrFail($id), Auth::user());
            session()->flash('status', 'Schedule paused.');
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());
        }
    }

    public function resume(int $id, ScheduleService $service): void
    {
        try {
            $service->resume(TaskSchedule::findOrFail($id), Auth::user());
            session()->flash('status', 'Schedule resumed.');
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());
        }
    }

    public function disable(int $id, ScheduleService $service): void
    {
        try {
            $service->disable(TaskSchedule::findOrFail($id), Auth::user());
            session()->flash('status', 'Schedule permanently disabled.');
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());
        }
    }

    public function openTransfer(int $id): void
    {
        $schedule = TaskSchedule::findOrFail($id);
        $this->authorize('transferOwnership', $schedule);
        $this->transferringId = $schedule->id;
        $this->newOwnerId = $schedule->owner_id;
        $this->transferReason = '';
    }

    public function saveTransfer(ScheduleService $service): void
    {
        $this->validate([
            'newOwnerId' => ['required', 'integer', 'exists:users,id'],
            'transferReason' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $service->transferOwnership(
                TaskSchedule::findOrFail($this->transferringId),
                User::findOrFail($this->newOwnerId),
                $this->transferReason,
                Auth::user()
            );
            $this->transferringId = null;
            session()->flash('status', 'Schedule ownership transferred.');
        } catch (ValidationException $e) {
            session()->flash('error', collect($e->errors())->flatten()->first());
        }
    }

    public function render()
    {
        $user = Auth::user();

        $schedules = TaskSchedule::query()
            ->visibleTo($user)
            ->with(['category', 'department', 'owner', 'assignments.user'])
            ->when($this->stateFilter !== '', fn ($q) => $q->where('state', $this->stateFilter))
            ->orderByDesc('created_at')
            ->paginate(15);

        $viewingSchedule = $this->viewingId
            ? TaskSchedule::with(['generatedTasks' => fn ($q) => $q->limit(25)])->find($this->viewingId)
            : null;

        return view('livewire.schedules.schedule-manager', [
            'schedules' => $schedules,
            'viewingSchedule' => $viewingSchedule,
            'states' => ScheduleState::cases(),
            'frequencies' => ScheduleFrequency::cases(),
            'categories' => TaskCategory::query()->active()->orderBy('name')->get(),
            'departments' => Department::query()->active()->orderBy('name')->get(),
            'activeStaff' => User::query()->active()->orderBy('name')->get(),
            'eligibleOwners' => User::query()->active()->whereIn('role', [Role::Admin->value, Role::Assigner->value])->orderBy('name')->get(),
            'isAdmin' => $user->isAdmin(),
        ]);
    }
}
