<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Admin\DepartmentManager;
use App\Livewire\Admin\SettingsManager;
use App\Livewire\Admin\UserManager;
use App\Models\Department;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\SettingService;
use Database\Seeders\TaskCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class Phase1FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_public_registration_and_login_logout_work(): void
    {
        $this->get('/register')->assertStatus(404);

        $user = User::factory()->staff()->create([
            'email' => 's1@kyamch.test',
            'password' => Hash::make('SecretPass123'),
        ]);

        $this->post('/login', [
            'email' => 's1@kyamch.test',
            'password' => 'SecretPass123',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_forced_password_change_blocks_dashboard_until_updated(): void
    {
        $user = User::factory()->assigner()->mustChangePassword()->create([
            'password' => Hash::make('TempPass1234'),
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect('/change-password');

        $this->actingAs($user)
            ->post('/change-password', [
                'current_password' => 'TempPass1234',
                'password' => 'NewStrongPass99',
                'password_confirmation' => 'NewStrongPass99',
            ])
            ->assertRedirect('/dashboard');

        $this->assertFalse($user->fresh()->must_change_password);

        $this->actingAs($user->fresh())
            ->get('/dashboard')
            ->assertOk();
    }

    public function test_inactive_user_cannot_login_or_continue_session(): void
    {
        $inactive = User::factory()->staff()->inactive()->create([
            'email' => 's4@kyamch.test',
            'password' => Hash::make('SecretPass123'),
        ]);

        $this->post('/login', [
            'email' => 's4@kyamch.test',
            'password' => 'SecretPass123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $active = User::factory()->staff()->create();
        $this->actingAs($active)->get('/dashboard')->assertOk();

        $active->is_active = false;
        $active->save();

        $this->actingAs($active)->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_role_isolation_blocks_staff_and_assigner_from_admin_routes(): void
    {
        $staff = User::factory()->staff()->create();
        $assigner = User::factory()->assigner()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($staff)->get('/admin/users')->assertForbidden();
        $this->actingAs($staff)->get('/admin/settings')->assertForbidden();
        $this->actingAs($staff)->get('/tasks')->assertForbidden();

        $this->actingAs($assigner)->get('/admin/users')->assertForbidden();
        $this->actingAs($assigner)->get('/admin/settings')->assertForbidden();

        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/departments')->assertOk();
        $this->actingAs($admin)->get('/admin/locations')->assertNotFound();
        $this->actingAs($admin)->get('/admin/categories')->assertOk();
        $this->actingAs($admin)->get('/admin/settings')->assertOk();
    }

    public function test_cannot_deactivate_last_active_admin(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(UserManager::class)
            ->call('toggleActive', $admin->id);

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_master_data_uniqueness_and_deactivation(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(DepartmentManager::class)
            ->call('openCreate')
            ->set('name', 'Cardiology')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($admin)
            ->test(DepartmentManager::class)
            ->call('openCreate')
            ->set('name', 'Cardiology')
            ->call('save')
            ->assertHasErrors(['name']);

        $dept = Department::where('name', 'Cardiology')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(DepartmentManager::class)
            ->call('toggleActive', $dept->id);

        $this->assertFalse($dept->fresh()->is_active);
    }

    public function test_category_seeder_is_idempotent(): void
    {
        $this->seed(TaskCategorySeeder::class);
        $this->seed(TaskCategorySeeder::class);

        $this->assertSame(4, TaskCategory::count());
    }

    public function test_admin_can_update_settings_and_create_admin_command_works(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(SettingsManager::class)
            ->set('task_prefix', 'kyam')
            ->set('upload_max_mb', 8)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('KYAM', app(SettingService::class)->get('task_prefix'));

        $this->artisan('tms:create-admin', [
            '--name' => 'Second Admin',
            '--email' => 'admin2@kyamch.test',
        ])
            ->expectsQuestion('Administrator password (min 8 chars, hidden)', '12345678')
            ->expectsQuestion('Confirm password', '12345678')
            ->assertExitCode(0);

        $created = User::where('email', 'admin2@kyamch.test')->first();
        $this->assertNotNull($created);
        $this->assertSame(Role::Admin, $created->role);
        $this->assertTrue($created->is_active);
    }
}
