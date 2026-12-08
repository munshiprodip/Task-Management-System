<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Tasks\CreateTask;
use App\Models\Department;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\User;
use App\Services\MonitorQueryService;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BilingualAndLayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Department $dept;

    private TaskCategory $cat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->dept = Department::create(['name' => 'IT Support / আইটি', 'is_active' => true]);
        $this->cat = TaskCategory::create(['name' => 'Hardware / হার্ডওয়্যার', 'is_active' => true]);
    }

    public function test_bangla_and_mixed_unicode_tasks_persist_search_export_and_monitor(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateTask::class)
            ->set('request_source', 'phone')
            ->set('requester_name', 'ডাঃ করিম')
            ->set('category_id', (string) $this->cat->id)
            ->set('department_id', (string) $this->dept->id)
            ->set('title', 'কম্পিউটার সমস্যা — Ward 3')
            ->set('description', 'আমার কম্পিউটার কাজ করছে না, সমাধান করা হয়েছে কিনা দেখুন।')
            ->call('submit')
            ->assertHasNoErrors();

        $task = Task::query()->firstOrFail();
        $this->assertSame('কম্পিউটার সমস্যা — Ward 3', $task->title);
        $this->assertSame('ডাঃ করিম', $task->requester_name);

        // Searchable in task list
        $this->get(route('tasks.index'))
            ->assertOk()
            ->assertSee('কম্পিউটার সমস্যা — Ward 3');

        // Exportable in CSV with UTF-8 content
        $csvResponse = $this->get(route('reports.export'));
        $csvResponse->assertOk();
        $this->assertStringContainsString('কম্পিউটার সমস্যা — Ward 3', $csvResponse->streamedContent());

        // Visible in monitoring snapshot
        $snapshot = app(MonitorQueryService::class)->snapshot(app(SettingService::class)->all());
        $this->assertSame('কম্পিউটার সমস্যা — Ward 3', $snapshot['queue_tasks'][0]['title']);
    }

    public function test_layout_renders_fixed_sidebar_and_bilingual_controls(): void
    {
        $this->actingAs($this->admin);

        $response = $this->get(route('tasks.create'));
        $response->assertOk()
            ->assertSee('fixed inset-y-0 left-0', false)
            ->assertSee('h-[100dvh]', false)
            ->assertSee('min-h-0 flex-1 space-y-1 overflow-y-auto', false)
            ->assertSee('tmsBilingualInput', false)
            ->assertSee('বাংলা');
    }
}
