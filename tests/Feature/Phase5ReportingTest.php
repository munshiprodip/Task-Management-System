<?php

namespace Tests\Feature;

use App\Enums\RequestSource;
use App\Models\Department;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\ReportQueryService;
use App\Services\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase5ReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_count_distinct_tasks_and_neutralize_csv_formula_injection(): void
    {
        $r1 = User::factory()->assigner()->create();
        $s1 = User::factory()->staff()->create(['name' => 'Staff S1']);
        $s2 = User::factory()->staff()->create(['name' => 'Staff S2']);
        $cat = TaskCategory::factory()->create();
        $dept = Department::factory()->create();

        $taskService = app(TaskService::class);
        $task = $taskService->createTask([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => '=CMD("calc")',
            'description' => 'Formula injection test',
            'staff_ids' => [$s1->id, $s2->id],
        ], $r1);

        // Remove S1 so S1 is historical in staff-wise report
        $taskService->syncAssignments($task, [$s2->id], $task->lock_version, $r1);

        $reports = app(ReportQueryService::class);
        $deptSummary = $reports->departmentSummary($r1, []);
        $this->assertCount(1, $deptSummary);
        $this->assertEquals(1, $deptSummary->first()->total_count);

        $staffRows = $reports->buildStaffWiseQuery($r1, [])->get();
        $this->assertCount(2, $staffRows);

        // Staff cannot export CSV
        $this->actingAs($s1)->get(route('reports.export'))->assertForbidden();

        // Assigner can export CSV and formula cell is neutralized with leading apostrophe
        $response = $this->actingAs($r1)->get(route('reports.export', ['preset' => 'all']));
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=CMD", $csv);
    }

    public function test_dashboard_queues_are_ownership_aware(): void
    {
        $admin = User::factory()->admin()->create();
        $r1 = User::factory()->assigner()->create();
        $r2 = User::factory()->assigner()->create();
        $s1 = User::factory()->staff()->create();
        $cat = TaskCategory::factory()->create();
        $dept = Department::factory()->create();

        $taskService = app(TaskService::class);
        $t1 = $taskService->createTask([
            'category_id' => $cat->id,
            'department_id' => $dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'R1 Task',
            'description' => 'Desc',
            'staff_ids' => [$s1->id],
        ], $r1);

        $taskService->resolveTask($t1, 'Fixed', $t1->lock_version, $s1);

        $this->actingAs($r1)->get(route('queues.verification'))->assertSee('R1 Task');
        $this->actingAs($r2)->get(route('queues.verification'))->assertDontSee('R1 Task');
        $this->actingAs($admin)->get(route('queues.verification'))->assertSee('R1 Task');
    }
}
