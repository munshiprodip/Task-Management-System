<?php

namespace Tests\Feature;

use App\Enums\RequestSource;
use App\Enums\Role;
use App\Enums\ScheduleFrequency;
use App\Enums\TaskStatus;
use App\Livewire\Admin\UserManager;
use App\Livewire\Profile;
use App\Livewire\TaskQueue\TaskQueue;
use App\Models\Department;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\ScheduleService;
use App\Services\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class Version11ChangeRequestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cr02_location_schema_and_routes_are_removed(): void
    {
        $this->assertFalse(Schema::hasTable('locations'));
        $this->assertFalse(Schema::hasColumn('tasks', 'location_id'));
        $this->assertFalse(Schema::hasColumn('tasks', 'location_detail'));
        $this->assertFalse(Schema::hasColumn('task_schedules', 'location_id'));
        $this->assertFalse(Schema::hasColumn('task_schedules', 'location_detail'));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/locations')->assertNotFound();
    }

    public function test_cr03_password_policy_accepts_8_char_any_composition_and_rejects_7_chars(): void
    {
        $admin = User::factory()->admin()->create();

        // Admin user creation: 7 chars rejected, 8 digits accepted, 8 letters accepted
        Livewire::actingAs($admin)
            ->test(UserManager::class)
            ->call('openCreate')
            ->set('name', 'Short Pass')
            ->set('email', 'short@kyamch.test')
            ->set('role', Role::Staff->value)
            ->set('temporary_password', '1234567')
            ->call('saveUser')
            ->assertHasErrors(['temporary_password']);

        Livewire::actingAs($admin)
            ->test(UserManager::class)
            ->call('openCreate')
            ->set('name', 'Digits Only')
            ->set('email', 'digits@kyamch.test')
            ->set('role', Role::Staff->value)
            ->set('temporary_password', '12345678')
            ->call('saveUser')
            ->assertHasNoErrors();

        $digitsUser = User::where('email', 'digits@kyamch.test')->firstOrFail();

        // Forced password change with letters-only 8 chars
        $this->actingAs($digitsUser)
            ->post('/change-password', [
                'current_password' => '12345678',
                'password' => 'abcdefgh',
                'password_confirmation' => 'abcdefgh',
            ])
            ->assertRedirect('/dashboard');

        // Profile password change with 7 chars rejected, 8 digits accepted
        Livewire::actingAs($digitsUser->fresh())
            ->test(Profile::class)
            ->set('current_password', 'abcdefgh')
            ->set('password', '1234567')
            ->set('password_confirmation', '1234567')
            ->call('updatePassword')
            ->assertHasErrors(['password']);

        Livewire::actingAs($digitsUser->fresh())
            ->test(Profile::class)
            ->set('current_password', 'abcdefgh')
            ->set('password', '87654321')
            ->set('password_confirmation', '87654321')
            ->call('updatePassword')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('87654321', $digitsUser->fresh()->password));
    }

    public function test_cr01_universal_assignment_and_my_tasks_for_all_roles(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin A']);
        $r1 = User::factory()->assigner()->create(['name' => 'Assigner R1']);
        $r2 = User::factory()->assigner()->create(['name' => 'Assigner R2']);
        $s1 = User::factory()->staff()->create(['name' => 'Staff S1']);
        $cat = TaskCategory::factory()->create(['name' => 'User Support']);
        $dept = Department::factory()->create(['name' => 'ICU']);

        $taskService = app(TaskService::class);

        // Assign Admin A, Assigner R2, and Staff S1 together
        $task = $taskService->createTask([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Universal Assignment Task',
            'description' => 'All roles assigned.',
            'staff_ids' => [$admin->id, $r2->id, $s1->id],
        ], $r1);

        $this->assertCount(3, $task->activeAssignments);

        // All three see it in My Tasks; R1 (unassigned) does NOT see it in My Tasks
        $this->actingAs($admin)->get(route('my-tasks.index'))->assertOk()->assertSee('Universal Assignment Task');
        $this->actingAs($r2)->get(route('my-tasks.index'))->assertOk()->assertSee('Universal Assignment Task');
        $this->actingAs($s1)->get(route('my-tasks.index'))->assertOk()->assertSee('Universal Assignment Task');
        $this->actingAs($r1)->get(route('my-tasks.index'))->assertOk()->assertDontSee('Universal Assignment Task');

        // Admin A (as assigned member) can start and resolve; R1 (owner) completes
        $task = $taskService->startWork($task, $task->lock_version, $admin);
        $this->assertSame(TaskStatus::InProgress, $task->status);

        $task = $taskService->resolveTask($task, 'Resolved by admin member.', $task->lock_version, $admin);
        $this->assertSame(TaskStatus::Resolved, $task->status);

        $task = $taskService->completeTask($task, 'Verified by R1.', $task->lock_version, $r1);
        $this->assertSame(TaskStatus::Completed, $task->status);

        // Schedule with Admin, Assigner, and Staff together
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 09:00:00', 'Asia/Dhaka'));
        $schedService = app(ScheduleService::class);
        $schedule = $schedService->createSchedule([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'title' => 'All-Role Scheduled Check',
            'description' => 'Test.',
            'frequency' => ScheduleFrequency::Once->value,
            'first_run_local' => '2026-12-07 09:00',
            'staff_ids' => [$admin->id, $r2->id, $s1->id],
        ], $r1);

        $res = $schedService->generateDueTasks();
        $this->assertSame(1, $res['generated']);
        $genTask = Task::where('schedule_id', $schedule->id)->firstOrFail();
        $this->assertCount(3, $genTask->activeAssignments);
        CarbonImmutable::setTestNow();
    }

    public function test_cr04_common_task_queue_and_atomic_claim(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin A']);
        $r1 = User::factory()->assigner()->create(['name' => 'Assigner R1']);
        $s1 = User::factory()->staff()->create(['name' => 'Staff S1']);
        $s2 = User::factory()->staff()->create(['name' => 'Staff S2']);
        $cat = TaskCategory::factory()->create(['name' => 'User Support']);
        $dept = Department::factory()->create(['name' => 'OPD']);

        $taskService = app(TaskService::class);

        $openTask = $taskService->createTask([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'requester_name' => 'Private Requester',
            'requester_contact' => '01700000000',
            'request_source' => RequestSource::Phone->value,
            'title' => 'Queue Printer Issue',
            'description' => 'Secret detailed description',
            'staff_ids' => [],
        ], $r1);

        // Staff sees limited summary in queue, NOT requester contact or full description, and cannot open full detail before claiming
        $this->actingAs($s1)
            ->get(route('task-queue.index'))
            ->assertOk()
            ->assertSee('Queue Printer Issue')
            ->assertDontSee('01700000000')
            ->assertDontSee('Secret detailed description');

        $this->actingAs($s1)->get(route('tasks.show', $openTask))->assertForbidden();

        // S1 picks the task via Livewire
        Livewire::actingAs($s1)
            ->test(TaskQueue::class)
            ->call('pickTask', $openTask->id)
            ->assertRedirect(route('tasks.show', $openTask));

        $openTask->refresh();
        $this->assertSame(TaskStatus::Assigned, $openTask->status);
        $this->assertSame($r1->id, $openTask->assigned_by); // Owner preserved
        $this->assertTrue($openTask->hasActiveAssignee($s1->id));
        $this->assertSame(1, $r1->notifications()->count());

        // Now S1 can view detail and sees it in My Tasks; no longer in queue
        $this->actingAs($s1)->get(route('tasks.show', $openTask))->assertOk();
        $this->actingAs($s1)->get(route('my-tasks.index'))->assertSee('Queue Printer Issue');
        $this->actingAs($s2)->get(route('task-queue.index'))->assertDontSee('Queue Printer Issue');

        // Competing claim by S2 fails cleanly
        try {
            $taskService->claimTask($openTask, $s2);
            $this->fail('Expected ValidationException for already claimed task.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Owner R1 can add S2 afterward
        $taskService->syncAssignments($openTask, [$s1->id, $s2->id], $openTask->lock_version, $r1);
        $this->assertCount(2, $openTask->fresh()->activeAssignments);

        // Owner R1 self-claim on another Open task does not send redundant self-notification
        $openTask2 = $taskService->createTask([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Self Claim Test',
            'description' => 'Desc',
            'staff_ids' => [],
        ], $r1);

        $beforeNotifCount = $r1->notifications()->count();
        $taskService->claimTask($openTask2, $r1);
        $this->assertSame($beforeNotifCount, $r1->notifications()->count());
        $this->assertTrue($openTask2->fresh()->hasActiveAssignee($r1->id));

        // Admin can also pick an Open task
        $openTask3 = $taskService->createTask([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Admin Claim Test',
            'description' => 'Desc',
            'staff_ids' => [],
        ], $r1);
        $taskService->claimTask($openTask3, $admin);
        $this->assertTrue($openTask3->fresh()->hasActiveAssignee($admin->id));
    }
}
