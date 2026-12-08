<?php

namespace Tests\Feature;

use App\Enums\RequestSource;
use App\Enums\ScheduleFrequency;
use App\Livewire\Admin\MonitorSettings;
use App\Models\Department;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\ScheduleService;
use App\Services\SettingService;
use App\Services\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use Tests\TestCase;

class MonitoringDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitor_token_security_revocation_and_ip_restriction(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create();

        // Disabled by default -> 403
        $this->get('/monitor/invalid-token')->assertForbidden();

        // Staff cannot access admin monitor settings
        $this->actingAs($staff)->get(route('admin.monitor-settings'))->assertForbidden();

        // Admin enables display and generates token + motion settings
        Livewire::actingAs($admin)
            ->test(MonitorSettings::class)
            ->set('monitor_enabled', true)
            ->set('monitor_animation_intensity', 'enhanced')
            ->set('monitor_tv_compat_mode', false)
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(SettingService::class);
        $token1 = Crypt::decryptString($settings->get('monitor_token_encrypted'));

        $this->get(route('monitor.show', ['token' => $token1]))
            ->assertOk()
            ->assertDontSee('Sign Out')
            ->assertSee('Department Operations Monitor');

        $this->get(route('monitor.data', ['token' => $token1]))
            ->assertOk()
            ->assertJsonStructure(['summary', 'active_tasks', 'queue_tasks', 'workload', 'resolved_tasks', 'upcoming_schedules', 'recent_activity']);

        // Invalid token -> 403
        $this->get('/monitor/wrong-token-123')->assertForbidden();

        // Regenerate token -> old token immediately returns 403, new token returns 200
        Livewire::actingAs($admin)
            ->test(MonitorSettings::class)
            ->call('regenerateToken');

        $token2 = Crypt::decryptString($settings->get('monitor_token_encrypted'));
        $this->assertNotSame($token1, $token2);

        $this->get(route('monitor.show', ['token' => $token1]))->assertForbidden();
        $this->get(route('monitor.show', ['token' => $token2]))->assertOk();

        // IP restriction blocks non-matching IP
        $settings->updateMany(['monitor_allowed_ips' => '10.99.99.99'], $admin);
        $this->get(route('monitor.show', ['token' => $token2]))->assertForbidden();

        // Allow 127.0.0.1 -> succeeds
        $settings->updateMany(['monitor_allowed_ips' => '127.0.0.1'], $admin);
        $this->get(route('monitor.show', ['token' => $token2]))->assertOk();
    }

    public function test_monitor_snapshot_counts_workload_schedules_and_privacy(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin A']);
        $r1 = User::factory()->assigner()->create(['name' => 'Assigner R1']);
        $s1 = User::factory()->staff()->create(['name' => 'Staff S1']);
        $cat = TaskCategory::factory()->create(['name' => 'User Support']);
        $dept = Department::factory()->create(['name' => 'ICU']);

        $settings = app(SettingService::class);
        $token = 'test-monitor-token-42';
        $settings->updateMany([
            'monitor_enabled' => true,
            'monitor_token_hash' => hash('sha256', $token),
            'monitor_token_encrypted' => Crypt::encryptString($token),
        ], $admin);

        $taskService = app(TaskService::class);

        // 1. Open unassigned task (with private description & requester contact that must NOT leak)
        $openTask = $taskService->createTask([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'requester_contact' => '01911223344',
            'request_source' => RequestSource::Phone->value,
            'title' => 'ICU Monitor Cable',
            'description' => 'Private internal notes should never appear on TV.',
            'staff_ids' => [],
        ], $r1);

        // 2. Multi-assigned task (Admin A + Staff S1) -> counts as 1 overall, 1 each in workload
        $multiTask = $taskService->createTask([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Central Oxygen Check',
            'description' => 'Check manifold.',
            'staff_ids' => [$admin->id, $s1->id],
        ], $r1);
        $multiTask = $taskService->startWork($multiTask, $multiTask->lock_version, $s1);

        // 3. Resolved task awaiting verification
        $resolvedTask = $taskService->createTask([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'request_source' => RequestSource::Form->value,
            'title' => 'Printer Toner',
            'description' => 'Replace toner.',
            'staff_ids' => [$s1->id],
        ], $r1);
        $taskService->resolveTask($resolvedTask, 'Secret resolution note', $resolvedTask->lock_version, $s1);

        // 4. Upcoming enabled schedule
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Dhaka'));
        app(ScheduleService::class)->createSchedule([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'title' => 'Evening Generator Inspection',
            'description' => 'Daily check.',
            'frequency' => ScheduleFrequency::Daily->value,
            'first_run_local' => '2026-12-07 18:00',
            'staff_ids' => [$s1->id],
        ], $r1);
        CarbonImmutable::setTestNow();

        $resp = $this->getJson(route('monitor.data', ['token' => $token]))->assertOk();
        $json = $resp->json();

        // Unique task counts
        $this->assertSame(1, $json['summary']['open']);
        $this->assertSame(0, $json['summary']['assigned']);
        $this->assertSame(1, $json['summary']['in_progress']);
        $this->assertSame(1, $json['summary']['resolved']);

        // Workload counts multiTask once for Admin A and once for Staff S1
        $workloadByName = collect($json['workload'])->keyBy('name');
        $this->assertSame(1, $workloadByName['Admin A']['in_progress']);
        $this->assertSame(1, $workloadByName['Staff S1']['in_progress']);

        // Private contact/description/resolution note not leaked
        $raw = $resp->getContent();
        $this->assertStringNotContainsString('01911223344', $raw);
        $this->assertStringNotContainsString('Private internal notes', $raw);
        $this->assertStringNotContainsString('Secret resolution note', $raw);

        // Upcoming schedule included with stable id and next_run_iso
        $this->assertCount(1, $json['upcoming_schedules']);
        $this->assertSame('Evening Generator Inspection', $json['upcoming_schedules'][0]['title']);
        $this->assertArrayHasKey('id', $json['upcoming_schedules'][0]);
        $this->assertNotEmpty($json['upcoming_schedules'][0]['next_run_iso']);
        $this->assertArrayHasKey('id', $json['active_tasks'][0]);
        $this->assertArrayHasKey('id', $json['queue_tasks'][0]);
        $this->assertArrayHasKey('id', $json['resolved_tasks'][0]);
        $this->assertArrayHasKey('id', $json['workload'][0]);

        // Claim open task -> queue drops to 0, assigned becomes 1
        $taskService->claimTask($openTask, $r1);
        $afterClaim = $this->getJson(route('monitor.data', ['token' => $token]))->json();
        $this->assertSame(0, $afterClaim['summary']['open']);
        $this->assertSame(1, $afterClaim['summary']['assigned']);
    }
}
