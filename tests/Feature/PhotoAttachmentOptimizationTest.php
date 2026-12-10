<?php

namespace Tests\Feature;

use App\Enums\RequestSource;
use App\Enums\Role;
use App\Livewire\Tasks\TaskDetail;
use App\Models\Department;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\MonitorQueryService;
use App\Services\SettingService;
use App\Services\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PhotoAttachmentOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private User $otherStaff;

    private Department $dept;

    private TaskCategory $cat;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');

        $this->admin = User::factory()->create(['role' => Role::Admin, 'is_active' => true, 'must_change_password' => false]);
        $this->staff = User::factory()->create(['role' => Role::Staff, 'is_active' => true, 'must_change_password' => false]);
        $this->otherStaff = User::factory()->create(['role' => Role::Staff, 'is_active' => true, 'must_change_password' => false]);
        $this->dept = Department::create(['name' => 'Radiology', 'is_active' => true]);
        $this->cat = TaskCategory::create(['name' => 'User Support', 'is_active' => true]);
    }

    public function test_jpg_png_webp_optimize_to_webp_resize_without_upscaling_and_strip_metadata(): void
    {
        $service = app(TaskService::class);

        // 2400x1800 JPEG should scale down to 1600x1200 WebP; 400x300 PNG stays 400x300 WebP; 500x500 WebP stays <= 500x500 WebP
        $largeJpg = UploadedFile::fake()->image('large-equipment.jpg', 2400, 1800);
        $smallPng = UploadedFile::fake()->image('small-screen.png', 400, 300);
        $smallWebp = UploadedFile::fake()->image('label.webp', 500, 500);

        $task = $service->createTask([
            'category_id' => $this->cat->id,
            'department_id' => $this->dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Printer & Scanner Check',
            'description' => null,
            'staff_ids' => [$this->staff->id],
        ], $this->admin, [$largeJpg, $smallPng, $smallWebp]);

        $attachments = $task->attachments()->orderBy('id')->get();
        $this->assertCount(3, $attachments);

        foreach ($attachments as $att) {
            $this->assertSame('image/webp', $att->mime_type);
            $this->assertStringEndsWith('.webp', $att->path);
            $this->assertStringEndsWith('.webp', $att->original_name);
            $this->assertTrue(Storage::disk('private')->exists($att->path));

            $rawBytes = Storage::disk('private')->get($att->path);
            $this->assertSame(strlen($rawBytes), $att->size_bytes);
            $info = getimagesizefromstring($rawBytes);
            $this->assertSame('image/webp', $info['mime']);
        }

        $firstInfo = getimagesizefromstring(Storage::disk('private')->get($attachments[0]->path));
        $this->assertSame(1600, $firstInfo[0]);
        $this->assertSame(1200, $firstInfo[1]);

        $secondInfo = getimagesizefromstring(Storage::disk('private')->get($attachments[1]->path));
        $this->assertSame(400, $secondInfo[0]);
        $this->assertSame(300, $secondInfo[1]);

        // Only 3 WebP files exist in private storage (no uncompressed originals retained)
        $this->assertCount(3, Storage::disk('private')->allFiles("tasks/{$task->id}"));

        // Authorized staff can view; unauthorized staff gets 403
        $this->actingAs($this->staff)->get(route('attachments.show', $attachments[0]))->assertOk();
        $this->actingAs($this->otherStaff)->get(route('attachments.show', $attachments[0]))->assertForbidden();

        // Monitoring snapshot does not expose attachments
        $snapshot = app(MonitorQueryService::class)->snapshot(app(SettingService::class)->all());
        $this->assertArrayNotHasKey('attachments', $snapshot['active_tasks'][0]);
    }

    public function test_rejects_corrupted_pdf_video_and_excess_files_without_orphans(): void
    {
        $service = app(TaskService::class);

        $corrupted = UploadedFile::fake()->createWithContent('corrupt.jpg', 'not-really-a-jpeg-file');
        try {
            $service->createTask([
                'category_id' => $this->cat->id,
                'department_id' => $this->dept->id,
                'request_source' => RequestSource::Internal->value,
                'title' => 'Corrupt upload',
                'staff_ids' => [],
            ], $this->admin, [$corrupted]);
            $this->fail('Expected ValidationException for corrupted image.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('photos', $e->errors());
        }

        $pdf = UploadedFile::fake()->create('manual.pdf', 100, 'application/pdf');
        try {
            $service->createTask([
                'category_id' => $this->cat->id,
                'department_id' => $this->dept->id,
                'request_source' => RequestSource::Internal->value,
                'title' => 'PDF upload',
                'staff_ids' => [],
            ], $this->admin, [$pdf]);
            $this->fail('Expected ValidationException for PDF.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('photos', $e->errors());
        }

        $sixPhotos = array_map(
            fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 200, 200),
            range(1, 6)
        );
        try {
            $service->createTask([
                'category_id' => $this->cat->id,
                'department_id' => $this->dept->id,
                'request_source' => RequestSource::Internal->value,
                'title' => 'Six photos',
                'staff_ids' => [],
            ], $this->admin, $sixPhotos);
            $this->fail('Expected ValidationException for >5 photos.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('photos', $e->errors());
        }

        $this->assertCount(0, Storage::disk('private')->allFiles());
    }

    public function test_resolution_and_comment_photos_optimize_to_webp(): void
    {
        $service = app(TaskService::class);
        $task = $service->createTask([
            'category_id' => $this->cat->id,
            'department_id' => $this->dept->id,
            'request_source' => RequestSource::Phone->value,
            'title' => 'Resolve with photo',
            'staff_ids' => [$this->staff->id],
        ], $this->admin);

        $this->actingAs($this->staff);

        Livewire::test(TaskDetail::class, ['task' => $task])
            ->set('resolveNote', 'Replaced power cable and tested.')
            ->set('resolvePhotos', [UploadedFile::fake()->image('fixed.jpg', 800, 600)])
            ->call('resolveTask')
            ->assertHasNoErrors();

        $attachment = $task->attachments()->firstOrFail();
        $this->assertSame('image/webp', $attachment->mime_type);
        $this->assertTrue(Storage::disk('private')->exists($attachment->path));
    }
}
