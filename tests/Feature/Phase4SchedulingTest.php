<?php

namespace Tests\Feature;

use App\Enums\ScheduleFrequency;
use App\Enums\ScheduleState;
use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\RecurrenceCalculator;
use App\Services\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase4SchedulingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $r1;

    private User $r2;

    private User $s1;

    private User $s2;

    private TaskCategory $category;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->r1 = User::factory()->assigner()->create();
        $this->r2 = User::factory()->assigner()->create();
        $this->s1 = User::factory()->staff()->create();
        $this->s2 = User::factory()->staff()->create();
        $this->category = TaskCategory::factory()->create(['name' => 'Scheduled Task']);
        $this->department = Department::factory()->create(['name' => 'IT Support']);
    }

    public function test_monthly_jan_31_clamps_to_feb_and_restores_in_march_including_leap_year(): void
    {
        $calc = app(RecurrenceCalculator::class);

        // 2028 is a leap year; anchor Jan 31 2028 09:00 Asia/Dhaka = 03:00 UTC
        $jan31Utc = CarbonImmutable::parse('2028-01-31 09:00:00', 'Asia/Dhaka')->setTimezone('UTC');
        $febUtc = $calc->nextOccurrence($jan31Utc, $jan31Utc, ScheduleFrequency::Monthly);
        $this->assertSame('2028-02-29 09:00', $febUtc->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'));

        $marUtc = $calc->nextOccurrence($jan31Utc, $febUtc, ScheduleFrequency::Monthly);
        $this->assertSame('2028-03-31 09:00', $marUtc->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'));

        // Non-leap year 2027
        $jan31NonLeap = CarbonImmutable::parse('2027-01-31 09:00:00', 'Asia/Dhaka')->setTimezone('UTC');
        $febNonLeap = $calc->nextOccurrence($jan31NonLeap, $jan31NonLeap, ScheduleFrequency::Monthly);
        $this->assertSame('2027-02-28 09:00', $febNonLeap->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'));
    }

    public function test_one_time_schedule_generates_once_and_finishes(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 10:00:00', 'Asia/Dhaka'));
        $service = app(ScheduleService::class);

        $schedule = $service->createSchedule([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'title' => 'Server Rack Dusting',
            'description' => 'Monthly rack clean.',
            'frequency' => ScheduleFrequency::Once->value,
            'first_run_local' => '2026-12-07 10:15',
            'staff_ids' => [$this->s1->id],
        ], $this->r1);

        // Before due minute -> 0 generated
        $resBefore = $service->generateDueTasks();
        $this->assertSame(0, $resBefore['generated']);

        // At due minute -> 1 generated, schedule becomes finished
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 10:15:00', 'Asia/Dhaka'));
        $resAt = $service->generateDueTasks();
        $this->assertSame(1, $resAt['generated']);

        // Second run -> 0 generated (idempotent)
        $resTwice = $service->generateDueTasks();
        $this->assertSame(0, $resTwice['generated']);

        $schedule->refresh();
        $this->assertSame(ScheduleState::Finished, $schedule->state);
        $this->assertNull($schedule->next_run_at);

        $task = Task::where('schedule_id', $schedule->id)->firstOrFail();
        $this->assertSame(TaskStatus::Assigned, $task->status);
        $this->assertSame($this->r1->id, $task->assigned_by);

        CarbonImmutable::setTestNow();
    }

    public function test_downtime_catch_up_and_inclusive_end_date_and_midnight_timezone(): void
    {
        // Test around midnight Asia/Dhaka (00:30 BDT = 18:30 UTC previous day)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 00:00:00', 'Asia/Dhaka'));
        $service = app(ScheduleService::class);

        $schedule = $service->createSchedule([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'title' => 'Midnight Backup Check',
            'description' => 'Verify backup log.',
            'frequency' => ScheduleFrequency::Daily->value,
            'first_run_local' => '2026-12-07 00:30',
            'end_date' => '2026-12-09',
            'staff_ids' => [$this->s1->id],
        ], $this->r1);

        // Simulate downtime until Dec 10 02:00 BDT -> Dec 7, Dec 8, Dec 9 all due and caught up!
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 02:00:00', 'Asia/Dhaka'));
        $res = $service->generateDueTasks();
        $this->assertSame(3, $res['generated']);

        $schedule->refresh();
        $this->assertSame(ScheduleState::Finished, $schedule->state);
        $this->assertSame(3, Task::where('schedule_id', $schedule->id)->count());

        CarbonImmutable::setTestNow();
    }

    public function test_pause_resume_skips_paused_occurrences_and_disable_is_irreversible(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Dhaka'));
        $service = app(ScheduleService::class);

        $schedule = $service->createSchedule([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'title' => 'Daily Generator Check',
            'description' => 'Check fuel level.',
            'frequency' => ScheduleFrequency::Daily->value,
            'first_run_local' => '2026-12-07 09:00',
            'staff_ids' => [$this->s1->id],
        ], $this->r1);

        $service->pause($schedule, $this->r1);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Dhaka'));
        $this->assertSame(0, $service->generateDueTasks()['generated']);

        // Resume at Dec 10 10:00 BDT -> next run should be Dec 11 09:00 BDT (Dec 7-10 skipped)
        $resumed = $service->resume($schedule, $this->r1);
        $this->assertSame('2026-12-11 09:00', $resumed->next_run_at->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'));

        $disabled = $service->disable($resumed, $this->r1);
        $this->assertSame(ScheduleState::Disabled, $disabled->state);

        $this->expectException(ValidationException::class);
        $service->resume($disabled, $this->r1);

        CarbonImmutable::setTestNow();
    }

    public function test_invalid_schedule_records_deduped_error_and_recovers_when_fixed(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Dhaka'));
        $service = app(ScheduleService::class);

        $schedule = $service->createSchedule([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'title' => 'Ward Check',
            'description' => 'Check terminals.',
            'frequency' => ScheduleFrequency::Daily->value,
            'first_run_local' => '2026-12-07 09:00',
            'staff_ids' => [$this->s1->id],
        ], $this->r1);

        // Deactivate category directly to simulate invalidation
        $this->category->update(['is_active' => false]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 09:05:00', 'Asia/Dhaka'));
        $res1 = $service->generateDueTasks();
        $this->assertSame(0, $res1['generated']);
        $this->assertSame(1, $res1['errors']);
        $this->assertSame(1, $this->r1->notifications()->count());

        // Second run with same unchanged error does not duplicate notification
        $service->generateDueTasks();
        $this->assertSame(1, $this->r1->notifications()->count());

        // Fix category and retry -> generates task and clears last_error
        $this->category->update(['is_active' => true]);
        $res2 = $service->generateDueTasks();
        $this->assertSame(1, $res2['generated']);
        $this->assertNull($schedule->fresh()->last_error);

        CarbonImmutable::setTestNow();
    }

    public function test_timing_edit_blocked_when_unprocessed_missed_occurrences_exist(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Dhaka'));
        $service = app(ScheduleService::class);

        $schedule = $service->createSchedule([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'title' => 'Missed Run Test',
            'description' => 'Test.',
            'frequency' => ScheduleFrequency::Daily->value,
            'first_run_local' => '2026-12-07 09:00',
            'staff_ids' => [$this->s1->id],
        ], $this->r1);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 10:00:00', 'Asia/Dhaka'));

        $this->expectException(ValidationException::class);
        $service->updateSchedule($schedule, [
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'title' => 'Missed Run Test',
            'description' => 'Test.',
            'frequency' => ScheduleFrequency::Weekly->value,
            'first_run_local' => '2026-12-08 11:00',
            'staff_ids' => [$this->s1->id],
        ], $schedule->lock_version, $this->r1);

        CarbonImmutable::setTestNow();
    }
}
