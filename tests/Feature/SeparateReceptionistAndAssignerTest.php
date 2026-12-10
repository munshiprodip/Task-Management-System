<?php

namespace Tests\Feature;

use App\Enums\RequestSource;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Livewire\Admin\UserManager;
use App\Livewire\Queues\VerificationQueue;
use App\Livewire\Tasks\CreateTask;
use App\Livewire\Tasks\TaskList;
use App\Models\Department;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\MonitorQueryService;
use App\Services\SettingService;
use App\Services\TaskService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SeparateReceptionistAndAssignerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $assigner;

    private User $receptionist;

    private User $staff;

    private Department $dept;

    private TaskCategory $cat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin One']);
        $this->assigner = User::factory()->assigner()->create(['name' => 'Assigner One']);
        $this->receptionist = User::factory()->receptionist()->create(['name' => 'Receptionist One']);
        $this->staff = User::factory()->staff()->create(['name' => 'Staff One']);

        $this->dept = Department::create(['name' => 'Emergency', 'is_active' => true]);
        $this->cat = TaskCategory::create(['name' => 'User Support', 'is_active' => true]);
    }

    public function test_four_roles_exist_and_user_manager_supports_all_four_and_all_are_assignable(): void
    {
        $this->assertSame('Administrator', Role::Admin->label());
        $this->assertSame('Assigner', Role::Assigner->label());
        $this->assertSame('Receptionist', Role::Receptionist->label());
        $this->assertSame('Technical Staff', Role::Staff->label());

        $this->actingAs($this->admin);
        Livewire::test(UserManager::class)
            ->call('openCreate')
            ->set('name', 'New Desk')
            ->set('email', 'desk01')
            ->set('role', Role::Receptionist->value)
            ->set('temporary_password', '12345678')
            ->call('saveUser')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'desk01', 'role' => 'receptionist']);

        // All 4 roles appear in CreateTask assignment options
        Livewire::test(CreateTask::class)
            ->assertSee('Admin One')
            ->assertSee('Assigner One')
            ->assertSee('Receptionist One')
            ->assertSee('Staff One');
    }

    public function test_receptionist_create_task_ui_hides_assignment_and_blocks_backend_assignment(): void
    {
        $this->actingAs($this->receptionist);

        $this->get(route('tasks.create'))
            ->assertOk()
            ->assertDontSee('3. User Assignment')
            ->assertSee('Common Task Queue')
            ->assertSee('Create Task');

        // Normal receptionist submission -> Open, assigned_by = null, created_by = receptionist
        Livewire::test(CreateTask::class)
            ->set('department_id', $this->dept->id)
            ->set('title', 'AC not cooling')
            ->call('submit')
            ->assertHasNoErrors();

        $task = Task::query()->latest('id')->firstOrFail();
        $this->assertSame(TaskStatus::Open, $task->status);
        $this->assertSame($this->receptionist->id, $task->created_by);
        $this->assertNull($task->assigned_by);
        $this->assertCount(0, $task->activeAssignments);

        // Assigners and Admins were notified
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->assigner->id,
        ]);

        // Backend guard rejects manipulated staff_ids from a Receptionist
        $this->expectException(AuthorizationException::class);
        app(TaskService::class)->createTask([
            'category_id' => $this->cat->id,
            'department_id' => $this->dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Bypass attempt',
            'staff_ids' => [$this->staff->id],
        ], $this->receptionist);
    }

    public function test_receptionist_created_task_picked_resolved_and_completed_by_assigner(): void
    {
        $service = app(TaskService::class);

        $task = $service->createTask([
            'category_id' => $this->cat->id,
            'department_id' => $this->dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Desk phone down',
        ], $this->receptionist);

        $this->assertNull($task->assigned_by);

        // Receptionist cannot complete, cancel, or manage assignments on it
        $this->assertFalse($this->receptionist->can('manageAssignments', $task));
        $this->assertFalse($this->receptionist->can('complete', $task));
        $this->assertFalse($this->receptionist->can('cancel', $task));

        // Staff picks task from queue: created_by preserved, assigned_by stays null
        $task = $service->claimTask($task, $this->staff);
        $this->assertSame($this->receptionist->id, $task->created_by);
        $this->assertNull($task->assigned_by);
        $this->assertSame(TaskStatus::Assigned, $task->status);

        // Staff resolves task
        $task = $service->resolveTask($task, 'Replaced handset cord.', $task->lock_version, $this->staff);
        $this->assertSame(TaskStatus::Resolved, $task->status);

        // Assigner sees it in Awaiting Verification and completes it, claiming responsibility
        $this->actingAs($this->assigner);
        Livewire::test(VerificationQueue::class)
            ->assertSee($task->task_no);

        $completed = $service->completeTask($task, 'Verified working.', $task->lock_version, $this->assigner);
        $this->assertSame(TaskStatus::Completed, $completed->status);
        $this->assertSame($this->assigner->id, $completed->assigned_by);
        $this->assertSame($this->receptionist->id, $completed->created_by);
    }

    public function test_receptionist_navigation_and_route_restrictions(): void
    {
        $this->actingAs($this->receptionist);

        // Allowed routes
        $this->get(route('dashboard'))->assertOk()->assertSee('My Created Tasks');
        $this->get(route('tasks.create'))->assertOk();
        $this->get(route('tasks.index'))->assertOk();
        $this->get(route('task-queue.index'))->assertOk();
        $this->get(route('my-tasks.index'))->assertOk();

        // Restricted routes
        $this->get(route('queues.verification'))->assertForbidden();
        $this->get(route('queues.reassignments'))->assertForbidden();
        $this->get(route('schedules.index'))->assertForbidden();
        $this->get(route('reports.index'))->assertForbidden();
        $this->get(route('admin.users'))->assertForbidden();

        // TaskList only shows tasks created by this receptionist
        $otherTask = app(TaskService::class)->createTask([
            'category_id' => $this->cat->id,
            'department_id' => $this->dept->id,
            'request_source' => RequestSource::Internal->value,
            'title' => 'Hidden Assigner Task',
            'staff_ids' => [$this->staff->id],
        ], $this->assigner);

        $ownTask = app(TaskService::class)->createTask([
            'category_id' => $this->cat->id,
            'department_id' => $this->dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Receptionist Own Task',
        ], $this->receptionist);

        Livewire::test(TaskList::class)
            ->assertSee('Receptionist Own Task')
            ->assertDontSee('Hidden Assigner Task');

        // Receptionist can also be assigned to a task and appears in Monitor workload
        app(TaskService::class)->syncAssignments($otherTask, [$this->receptionist->id, $this->staff->id], $otherTask->lock_version, $this->assigner);
        $snapshot = app(MonitorQueryService::class)->snapshot(app(SettingService::class)->all());
        $rolesInWorkload = collect($snapshot['workload'])->pluck('role', 'name')->all();
        $this->assertSame('Receptionist', $rolesInWorkload['Receptionist One'] ?? null);
    }
}
