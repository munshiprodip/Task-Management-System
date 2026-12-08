<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Livewire\Admin\UserManager;
use App\Livewire\Tasks\CreateTask;
use App\Livewire\Tasks\TaskDetail;
use App\Models\Department;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class BugFixesAndEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $assigner;

    private User $staff;

    private Department $dept;

    private TaskCategory $userSupport;

    private TaskCategory $otherCat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@kyamch.org',
            'role' => Role::Admin,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->assigner = User::factory()->create([
            'name' => 'Assigner User',
            'email' => 'assigner01',
            'role' => Role::Assigner,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->staff = User::factory()->create([
            'name' => 'Staff User',
            'email' => '100025',
            'role' => Role::Staff,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->dept = Department::create(['name' => 'OPD', 'is_active' => true]);
        $this->otherCat = TaskCategory::create(['name' => 'Hardware', 'is_active' => true]);
        $this->userSupport = TaskCategory::create(['name' => 'User Support', 'is_active' => true]);
    }

    public function test_cr01_cr02_cr03_create_task_defaults_optional_description_and_multi_user_assignment(): void
    {
        $this->actingAs($this->admin);

        // CR-03: User Support is selected by default
        Livewire::test(CreateTask::class)
            ->assertSet('category_id', $this->userSupport->id)
            ->set('department_id', $this->dept->id)
            ->set('title', 'Printer check without description')
            ->set('description', '')
            ->set('staff_ids', [$this->admin->id, $this->assigner->id, $this->staff->id])
            ->call('submit')
            ->assertHasNoErrors();

        $task = Task::query()->latest('id')->firstOrFail();
        $this->assertSame($this->userSupport->id, $task->category_id);
        $this->assertNull($task->description);
        $this->assertSame(TaskStatus::Assigned, $task->status);
        $this->assertCount(3, $task->activeAssignments);

        // TaskDetail handles empty description gracefully & allows editing without description
        $this->get(route('tasks.show', $task))
            ->assertOk()
            ->assertSee('No description provided.');

        Livewire::test(TaskDetail::class, ['task' => $task])
            ->call('openEditModal')
            ->assertSet('editCategoryId', $this->userSupport->id)
            ->set('editCategoryId', $this->otherCat->id)
            ->set('editDescription', '')
            ->call('saveEdit')
            ->assertHasNoErrors();

        $task->refresh();
        $this->assertSame($this->otherCat->id, $task->category_id);
        $this->assertNull($task->description);
    }

    public function test_cr03_inactive_user_support_leaves_category_unselected(): void
    {
        $this->userSupport->update(['is_active' => false]);
        $this->actingAs($this->admin);

        Livewire::test(CreateTask::class)
            ->assertSet('category_id', null);
    }

    public function test_cr04_cr05_username_and_email_auth_uniqueness_and_default_password_button(): void
    {
        $this->actingAs($this->admin);

        // Open create: password is empty by default; Set Default Password populates 12345678
        Livewire::test(UserManager::class)
            ->call('openCreate')
            ->assertSet('temporary_password', '')
            ->call('setDefaultTemporaryPassword')
            ->assertSet('temporary_password', '12345678')
            ->set('name', 'Mehedi Hasan')
            ->set('email', '  Mehedi.Hasan  ')
            ->set('role', Role::Staff->value)
            ->call('saveUser')
            ->assertHasNoErrors();

        $created = User::query()->where('email', 'mehedi.hasan')->firstOrFail();
        $this->assertTrue($created->must_change_password);
        $this->assertTrue(Hash::check('12345678', $created->password));

        // Case-insensitive duplicate rejected
        Livewire::test(UserManager::class)
            ->call('openCreate')
            ->set('name', 'Duplicate')
            ->set('email', 'MEHEDI.HASAN')
            ->set('role', Role::Staff->value)
            ->set('temporary_password', '12345678')
            ->call('saveUser')
            ->assertHasErrors(['email']);

        // Internal spaces rejected
        Livewire::test(UserManager::class)
            ->call('openCreate')
            ->set('name', 'Bad Space')
            ->set('email', 'bad user')
            ->set('role', Role::Staff->value)
            ->set('temporary_password', '12345678')
            ->call('saveUser')
            ->assertHasErrors(['email']);

        // Numeric-only username login works (case-insensitive)
        $this->post('/logout');
        $this->post('/login', [
            'email' => '100025',
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->staff);

        // Username login with forced password change
        $this->post('/logout');
        $this->post('/login', [
            'email' => 'MEHEDI.HASAN',
            'password' => '12345678',
        ])->assertRedirect(route('password.change'));

        // CLI admin creation with username
        $this->artisan('tms:create-admin', [
            '--name' => 'CLI Username Admin',
            '--email' => 'prodip',
        ])
            ->expectsQuestion('Administrator password (min 8 chars, hidden)', 'secret123')
            ->expectsQuestion('Confirm password', 'secret123')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['email' => 'prodip', 'role' => 'admin']);
    }
}
