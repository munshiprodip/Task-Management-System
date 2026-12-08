<?php

namespace Tests\Feature;

use App\Enums\ReassignmentStatus;
use App\Enums\RequestSource;
use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\ReassignmentService;
use App\Services\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase2And3WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $r1;

    private User $r2;

    private User $s1;

    private User $s2;

    private User $s3;

    private TaskCategory $category;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');

        $this->admin = User::factory()->admin()->create(['name' => 'Admin A']);
        $this->r1 = User::factory()->assigner()->create(['name' => 'Assigner R1']);
        $this->r2 = User::factory()->assigner()->create(['name' => 'Assigner R2']);
        $this->s1 = User::factory()->staff()->create(['name' => 'Staff S1']);
        $this->s2 = User::factory()->staff()->create(['name' => 'Staff S2']);
        $this->s3 = User::factory()->staff()->create(['name' => 'Staff S3']);

        $this->category = TaskCategory::factory()->create(['name' => 'User Support']);
        $this->department = Department::factory()->create(['name' => 'Radiology']);
    }

    public function test_create_open_and_assigned_tasks_and_idempotent_token(): void
    {
        $service = app(TaskService::class);
        $token = Str::uuid()->toString();

        $payload = [
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Printer offline',
            'description' => 'Reception printer not responding.',
            'staff_ids' => [],
        ];

        $openTask = $service->createTask($payload, $this->r1, [], $token);
        $this->assertSame(TaskStatus::Open, $openTask->status);
        $this->assertStringStartsWith('TSK-', $openTask->task_no);

        // Retry with same token & same payload returns same task
        $retryTask = $service->createTask($payload, $this->r1, [], $token);
        $this->assertSame($openTask->id, $retryTask->id);

        // Retry with same token & different payload fails
        $this->expectException(ValidationException::class);
        $service->createTask(array_merge($payload, ['title' => 'Different title']), $this->r1, [], $token);
    }

    public function test_full_lifecycle_start_resolve_return_reopen_complete_and_cancel(): void
    {
        $service = app(TaskService::class);

        $task = $service->createTask([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'request_source' => RequestSource::Form->value,
            'title' => 'AC water leak',
            'description' => 'Water dripping in corridor.',
            'staff_ids' => [$this->s1->id, $this->s2->id],
        ], $this->r1);

        $this->assertSame(TaskStatus::Assigned, $task->status);
        $this->assertCount(2, $task->activeAssignments);

        // S1 starts work
        $task = $service->startWork($task, $task->lock_version, $this->s1);
        $this->assertSame(TaskStatus::InProgress, $task->status);

        // Cannot remove all staff while InProgress
        try {
            $service->syncAssignments($task, [], $task->lock_version, $this->r1);
            $this->fail('Expected ValidationException when removing all staff from InProgress task.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // S2 resolves task
        $task = $service->resolveTask($task, 'Cleared drain pipe.', $task->lock_version, $this->s2);
        $this->assertSame(TaskStatus::Resolved, $task->status);
        $this->assertSame($this->s2->id, $task->resolved_by);

        // R2 (non-owner assigner) cannot complete R1's task
        $this->assertFalse($this->r2->can('complete', $task));

        // R1 returns task to work
        $task = $service->returnToWork($task, 'Still dripping slightly.', [], $task->lock_version, $this->r1);
        $this->assertSame(TaskStatus::InProgress, $task->status);
        $this->assertNull($task->resolved_by);

        // S1 resolves again, R1 completes
        $task = $service->resolveTask($task, 'Replaced elbow joint.', $task->lock_version, $this->s1);
        $task = $service->completeTask($task, 'Verified dry.', $task->lock_version, $this->r1);
        $this->assertSame(TaskStatus::Completed, $task->status);
        $this->assertSame($this->r1->id, $task->completed_by);

        // Completed task is read-only for comments
        $this->assertFalse($this->s1->can('comment', $task));

        // R1 reopens completed task
        $task = $service->reopenTask($task, 'Follow-up check requested.', [], $task->lock_version, $this->r1);
        $this->assertSame(TaskStatus::InProgress, $task->status);
        $this->assertNull($task->completed_by);

        // Cancel is terminal
        $task = $service->cancelTask($task, 'Unit replaced.', $task->lock_version, $this->r1);
        $this->assertSame(TaskStatus::Cancelled, $task->status);
        $this->assertFalse($this->r1->can('reopen', $task));
    }

    public function test_stale_lock_version_conflict_is_rejected(): void
    {
        $service = app(TaskService::class);
        $task = $service->createTask([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Network jack loose',
            'description' => 'Check wall port.',
            'staff_ids' => [$this->s1->id],
        ], $this->r1);

        $staleVersion = $task->lock_version;
        $task = $service->startWork($task, $staleVersion, $this->s1);

        $this->expectException(ValidationException::class);
        $service->resolveTask($task, 'Done', $staleVersion, $this->s1);
    }

    public function test_staff_idor_and_private_photo_authorization(): void
    {
        $service = app(TaskService::class);
        $photo = UploadedFile::fake()->image('issue.jpg', 400, 300);

        $task = $service->createTask([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Monitor flicker',
            'description' => 'Display flickering.',
            'staff_ids' => [$this->s1->id],
        ], $this->r1, [$photo]);

        $attachment = $task->attachments()->firstOrFail();

        // S1 can view task and private photo
        $this->actingAs($this->s1)->get(route('tasks.show', $task))->assertOk();
        $this->actingAs($this->s1)->get(route('attachments.show', $attachment))->assertOk();

        // S3 (unassigned) is denied both
        $this->actingAs($this->s3)->get(route('tasks.show', $task))->assertForbidden();
        $this->actingAs($this->s3)->get(route('attachments.show', $attachment))->assertForbidden();

        // Remove S1 (replace with S3); S1 immediately loses access
        $service->syncAssignments($task, [$this->s3->id], $task->lock_version, $this->r1);
        $this->actingAs($this->s1)->get(route('tasks.show', $task))->assertForbidden();
        $this->actingAs($this->s1)->get(route('attachments.show', $attachment))->assertForbidden();
    }

    public function test_rejects_svg_and_non_image_uploads(): void
    {
        $service = app(TaskService::class);
        $svg = UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->expectException(ValidationException::class);
        $service->createTask([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Bad upload test',
            'description' => 'Should reject SVG.',
            'staff_ids' => [],
        ], $this->r1, [$svg]);
    }

    public function test_reassignment_workflow_and_sole_assignee_guard(): void
    {
        $taskService = app(TaskService::class);
        $reassignService = app(ReassignmentService::class);

        $task = $taskService->createTask([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'UPS battery check',
            'description' => 'Check backup time.',
            'staff_ids' => [$this->s1->id],
        ], $this->r1);

        $req = $reassignService->requestReassignment($task, 'On another ward emergency.', $this->s1);
        $this->assertSame(ReassignmentStatus::Pending, $req->status);

        // Duplicate pending request rejected
        try {
            $reassignService->requestReassignment($task, 'Duplicate.', $this->s1);
            $this->fail('Expected duplicate reassignment ValidationException.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Approving sole assignee without replacement is rejected
        try {
            $reassignService->approve($req, [], 'OK', $this->r1);
            $this->fail('Expected sole assignee ValidationException.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Approve with S3 replacement succeeds atomically
        $approved = $reassignService->approve($req, [$this->s3->id], 'Assigned S3.', $this->r1);
        $this->assertSame(ReassignmentStatus::Approved, $approved->status);
        $this->assertFalse($task->fresh()->hasActiveAssignee($this->s1->id));
        $this->assertTrue($task->fresh()->hasActiveAssignee($this->s3->id));
    }

    public function test_ownership_transfer_and_notification_redaction(): void
    {
        $taskService = app(TaskService::class);
        $task = $taskService->createTask([
            'category_id' => $this->category->id,
            'department_id' => $this->department->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Switch port check',
            'description' => 'Verify uplink.',
            'staff_ids' => [$this->s1->id],
        ], $this->r1);

        // Admin transfers ownership from R1 to R2
        $task = $taskService->transferOwnership($task, $this->r2, 'R1 off duty.', $task->lock_version, $this->admin);
        $this->assertSame($this->r2->id, $task->assigned_by);
        $this->assertSame($this->r1->id, $task->created_by);

        // Remove S1, then S1 clicks old assignment notification -> denied cleanly
        $notif = $this->s1->notifications()->firstOrFail();
        $taskService->syncAssignments($task, [$this->s2->id], $task->lock_version, $this->r2);

        $this->actingAs($this->s1)
            ->get(route('notifications.open', $notif->id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('warning');
    }
}
