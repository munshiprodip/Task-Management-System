<?php

namespace Database\Seeders;

use App\Enums\CommentKind;
use App\Enums\ReassignmentStatus;
use App\Enums\RequestSource;
use App\Enums\Role;
use App\Enums\ScheduleFrequency;
use App\Enums\ScheduleState;
use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\ReassignmentRequest;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskAssignment;
use App\Models\TaskCategory;
use App\Models\TaskComment;
use App\Models\TaskSchedule;
use App\Models\TaskScheduleAssignment;
use App\Models\User;
use App\Notifications\TaskEventNotification;
use App\Services\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoDataSeeder cannot be executed in production.');

            return;
        }

        $this->call(TaskCategorySeeder::class);

        $now = CarbonImmutable::now('UTC');

        // 1. Synthetic Users (preserving any existing accounts)
        $users = [
            ['name' => 'Dr. Tariq Hasan', 'email' => 'admin.demo@kyamch.test', 'role' => Role::Admin],
            ['name' => 'Nusrat Jahan', 'email' => 'reception1@kyamch.test', 'role' => Role::Assigner],
            ['name' => 'Kamrul Islam', 'email' => 'reception2@kyamch.test', 'role' => Role::Assigner],
            ['name' => 'Rafiqul Alam', 'email' => 'tech1@kyamch.test', 'role' => Role::Staff],
            ['name' => 'Sadia Afrin', 'email' => 'tech2@kyamch.test', 'role' => Role::Staff],
            ['name' => 'Mehedi Hasan', 'email' => 'tech3@kyamch.test', 'role' => Role::Staff],
            ['name' => 'Farhana Yasmin', 'email' => 'tech4@kyamch.test', 'role' => Role::Staff],
        ];

        $userMap = [];
        foreach ($users as $u) {
            $user = User::query()->where('email', $u['email'])->first();
            if (! $user) {
                $user = new User;
                $user->name = $u['name'];
                $user->email = $u['email'];
                $user->password = Hash::make('demo1234');
                $user->role = $u['role'];
                $user->is_active = true;
                $user->must_change_password = false;
                $user->save();
            }
            $userMap[$u['email']] = $user;
        }

        $admin = $userMap['admin.demo@kyamch.test'];
        $r1 = $userMap['reception1@kyamch.test'];
        $r2 = $userMap['reception2@kyamch.test'];
        $s1 = $userMap['tech1@kyamch.test'];
        $s2 = $userMap['tech2@kyamch.test'];
        $s3 = $userMap['tech3@kyamch.test'];
        $s4 = $userMap['tech4@kyamch.test'];

        // 2. Departments
        $deptNames = ['ICU', 'Radiology', 'Emergency', 'OPD', 'Pathology Lab', 'Pharmacy', 'IT & Biomedical'];
        $depts = [];
        foreach ($deptNames as $name) {
            $depts[$name] = Department::firstOrCreate(['name' => $name], ['is_active' => true]);
        }

        $cats = TaskCategory::query()->get()->keyBy('name');

        // 3. Task Schedules + Schedule Assignments
        $schedules = [
            [
                'title' => 'Daily ICU Oxygen Manifold Pressure Check',
                'description' => 'Verify main and reserve oxygen manifold gauges and alarm panel.',
                'category' => 'Scheduled Task',
                'dept' => 'ICU',
                'freq' => ScheduleFrequency::Daily,
                'next' => $now->addHours(3),
                'state' => ScheduleState::Enabled,
                'staff' => [$s1->id, $s2->id],
            ],
            [
                'title' => 'Weekly Radiology UPS Battery Inspection',
                'description' => 'Inspect UPS battery voltage and cooling fans in CT room.',
                'category' => 'Maintenance Request',
                'dept' => 'Radiology',
                'freq' => ScheduleFrequency::Weekly,
                'next' => $now->addDays(2),
                'state' => ScheduleState::Enabled,
                'staff' => [$s3->id, $admin->id],
            ],
            [
                'title' => 'Monthly Server Room Dust & Filter Cleaning',
                'description' => 'Clean rack intake filters and verify AC temperature.',
                'category' => 'Scheduled Task',
                'dept' => 'IT & Biomedical',
                'freq' => ScheduleFrequency::Monthly,
                'next' => $now->addDays(7),
                'state' => ScheduleState::Enabled,
                'staff' => [$s1->id, $s4->id],
            ],
            [
                'title' => 'Paused Generator Load Test',
                'description' => 'Paused pending fuel tank maintenance.',
                'category' => 'Maintenance Request',
                'dept' => 'Emergency',
                'freq' => ScheduleFrequency::Weekly,
                'next' => null,
                'state' => ScheduleState::Paused,
                'staff' => [$s2->id],
            ],
        ];

        $firstSchedule = null;
        foreach ($schedules as $idx => $sData) {
            $sched = TaskSchedule::query()->where('title', $sData['title'])->first();
            if (! $sched) {
                $sched = new TaskSchedule;
                $sched->owner_id = $r1->id;
                $sched->created_by = $r1->id;
                $sched->category_id = $cats[$sData['category']]->id;
                $sched->department_id = $depts[$sData['dept']]->id;
                $sched->title = $sData['title'];
                $sched->description = $sData['description'];
                $sched->frequency = $sData['freq'];
                $sched->first_run_at = $now->subDays(2);
                $sched->next_run_at = $sData['next'];
                $sched->state = $sData['state'];
                $sched->change_history = [[
                    'at' => $now->subDays(2)->toIso8601String(),
                    'actor_id' => $r1->id,
                    'actor_name' => $r1->name,
                    'action' => 'created',
                ]];
                $sched->save();

                foreach ($sData['staff'] as $uid) {
                    $sa = new TaskScheduleAssignment;
                    $sa->schedule_id = $sched->id;
                    $sa->user_id = $uid;
                    $sa->save();
                }
            }
            if ($idx === 0) {
                $firstSchedule = $sched;
            }
        }

        // 4. Tasks across all statuses
        $taskSpecs = [
            // Open (Unassigned -> Common Task Queue)
            ['title' => 'OPD Registration Printer Paper Jam', 'dept' => 'OPD', 'cat' => 'User Support', 'src' => RequestSource::Phone, 'status' => TaskStatus::Open, 'owner' => $r1, 'staff' => [], 'req' => 'Counter 3'],
            ['title' => 'Emergency Triage LAN Port Loose', 'dept' => 'Emergency', 'cat' => 'User Support', 'src' => RequestSource::Form, 'status' => TaskStatus::Open, 'owner' => $r1, 'staff' => [], 'req' => 'Duty Nurse'],
            ['title' => 'Pharmacy Barcode Scanner Beeping', 'dept' => 'Pharmacy', 'cat' => 'Maintenance Request', 'src' => RequestSource::Phone, 'status' => TaskStatus::Open, 'owner' => $r2, 'staff' => [], 'req' => 'Dispensing Desk'],

            // Assigned
            ['title' => 'ICU Bed-4 Monitor Power Cord Replacement', 'dept' => 'ICU', 'cat' => 'Maintenance Request', 'src' => RequestSource::Phone, 'status' => TaskStatus::Assigned, 'owner' => $r1, 'staff' => [$s1, $s2], 'req' => 'ICU Sister'],
            ['title' => 'New Workstation Setup at Pathology', 'dept' => 'Pathology Lab', 'cat' => 'New Site Work', 'src' => RequestSource::Form, 'status' => TaskStatus::Assigned, 'owner' => $r2, 'staff' => [$s3, $r2], 'req' => 'Lab In-Charge'],

            // In Progress
            ['title' => 'Radiology PACS Viewer Freezing on Boot', 'dept' => 'Radiology', 'cat' => 'User Support', 'src' => RequestSource::Phone, 'status' => TaskStatus::InProgress, 'owner' => $r1, 'staff' => [$s1, $admin], 'req' => 'CT Console'],
            ['title' => 'Emergency Corridor AC Water Condensation', 'dept' => 'Emergency', 'cat' => 'Maintenance Request', 'src' => RequestSource::Form, 'status' => TaskStatus::InProgress, 'owner' => $r1, 'staff' => [$s2], 'req' => 'Ward Master'],
            ['title' => 'Biomedical UPS Calibration Check', 'dept' => 'IT & Biomedical', 'cat' => 'Scheduled Task', 'src' => RequestSource::Internal, 'status' => TaskStatus::InProgress, 'owner' => $r1, 'staff' => [$s4], 'schedule' => $firstSchedule],

            // Resolved (Awaiting Verification)
            ['title' => 'OPD Display Queue TV HDMI Cable Swap', 'dept' => 'OPD', 'cat' => 'Maintenance Request', 'src' => RequestSource::Phone, 'status' => TaskStatus::Resolved, 'owner' => $r1, 'staff' => [$s3], 'resolver' => $s3],
            ['title' => 'Pathology Label Printer Driver Reinstall', 'dept' => 'Pathology Lab', 'cat' => 'User Support', 'src' => RequestSource::Form, 'status' => TaskStatus::Resolved, 'owner' => $r2, 'staff' => [$s4], 'resolver' => $s4],

            // Completed Today
            ['title' => 'ICU Nurse Station Keyboard Replaced', 'dept' => 'ICU', 'cat' => 'User Support', 'src' => RequestSource::Phone, 'status' => TaskStatus::Completed, 'owner' => $r1, 'staff' => [$s1], 'resolver' => $s1, 'completer' => $r1],
            ['title' => 'Pharmacy Receipt Printer Roll & Feed Fix', 'dept' => 'Pharmacy', 'cat' => 'Maintenance Request', 'src' => RequestSource::Phone, 'status' => TaskStatus::Completed, 'owner' => $r2, 'staff' => [$s2], 'resolver' => $s2, 'completer' => $r2],

            // Cancelled
            ['title' => 'Duplicate Request: Old Ward Phone Extension', 'dept' => 'OPD', 'cat' => 'User Support', 'src' => RequestSource::Phone, 'status' => TaskStatus::Cancelled, 'owner' => $r1, 'staff' => []],
        ];

        foreach ($taskSpecs as $i => $spec) {
            if (Task::query()->where('title', $spec['title'])->exists()) {
                continue;
            }

            $createdAt = $now->subMinutes(180 - ($i * 10));
            $task = new Task;
            $task->task_no = 'TMP-'.Str::uuid()->toString();
            $task->category_id = $cats[$spec['cat']]->id;
            $task->department_id = $depts[$spec['dept']]->id;
            $task->requester_name = $spec['req'] ?? null;
            $task->request_source = $spec['src'];
            $task->title = $spec['title'];
            $task->description = 'Demo work item: '.$spec['title'].'.';
            $task->status = $spec['status'];
            $task->lock_version = 0;
            $task->created_by = $spec['owner']->id;
            $task->assigned_by = $spec['owner']->id;
            if (! empty($spec['schedule'])) {
                $task->schedule_id = $spec['schedule']->id;
                $task->scheduled_for = $createdAt;
            }
            if (! empty($spec['resolver'])) {
                $task->resolved_by = $spec['resolver']->id;
                $task->resolved_at = $createdAt->addMinutes(25);
            }
            if (! empty($spec['completer'])) {
                $task->completed_by = $spec['completer']->id;
                $task->completed_at = $now->subMinutes(15);
            }
            $task->created_at = $createdAt;
            $task->updated_at = $createdAt;
            $task->save();

            $task->task_no = sprintf('TSK-%s-%06d', $createdAt->setTimezone('Asia/Dhaka')->format('ymd'), $task->id);
            $task->save();

            // Activity: created
            $act = new TaskActivity;
            $act->task_id = $task->id;
            $act->actor_id = $spec['owner']->id;
            $act->event_type = ! empty($spec['schedule']) ? 'schedule_generated' : 'created';
            $act->to_status = $spec['status']->value;
            $act->metadata = ['task_no' => $task->task_no];
            $act->created_at = $createdAt;
            $act->save();

            foreach ($spec['staff'] as $member) {
                $assign = new TaskAssignment;
                $assign->task_id = $task->id;
                $assign->user_id = $member->id;
                $assign->assigned_by = $spec['owner']->id;
                $assign->assigned_at = $createdAt->addMinutes(1);
                $assign->active_marker = 1;
                $assign->save();

                $aAct = new TaskActivity;
                $aAct->task_id = $task->id;
                $aAct->actor_id = $spec['owner']->id;
                $aAct->event_type = 'assignment_added';
                $aAct->metadata = ['user_id' => $member->id, 'user_name' => $member->name];
                $aAct->created_at = $createdAt->addMinutes(1);
                $aAct->save();
            }

            if ($spec['status'] === TaskStatus::InProgress && count($spec['staff']) > 0) {
                $sAct = new TaskActivity;
                $sAct->task_id = $task->id;
                $sAct->actor_id = $spec['staff'][0]->id;
                $sAct->event_type = 'started';
                $sAct->from_status = TaskStatus::Assigned->value;
                $sAct->to_status = TaskStatus::InProgress->value;
                $sAct->created_at = $createdAt->addMinutes(5);
                $sAct->save();
            }

            if (! empty($spec['resolver'])) {
                $comment = new TaskComment;
                $comment->task_id = $task->id;
                $comment->user_id = $spec['resolver']->id;
                $comment->kind = CommentKind::Resolution;
                $comment->body = 'Completed inspection and verified normal operation.';
                $comment->created_at = $createdAt->addMinutes(25);
                $comment->save();

                $rAct = new TaskActivity;
                $rAct->task_id = $task->id;
                $rAct->actor_id = $spec['resolver']->id;
                $rAct->event_type = 'resolved';
                $rAct->from_status = TaskStatus::InProgress->value;
                $rAct->to_status = TaskStatus::Resolved->value;
                $rAct->metadata = ['comment_id' => $comment->id];
                $rAct->created_at = $createdAt->addMinutes(25);
                $rAct->save();
            }

            if (! empty($spec['completer'])) {
                $cAct = new TaskActivity;
                $cAct->task_id = $task->id;
                $cAct->actor_id = $spec['completer']->id;
                $cAct->event_type = 'completed';
                $cAct->from_status = TaskStatus::Resolved->value;
                $cAct->to_status = TaskStatus::Completed->value;
                $cAct->created_at = $now->subMinutes(15);
                $cAct->save();
            }
        }

        // 5. Pending Reassignment Request
        $inProgressTask = Task::query()->where('status', TaskStatus::InProgress->value)->first();
        if ($inProgressTask && ! ReassignmentRequest::query()->where('task_id', $inProgressTask->id)->exists()) {
            $firstMemberId = $inProgressTask->activeAssignments()->value('user_id');
            if ($firstMemberId) {
                $req = new ReassignmentRequest;
                $req->task_id = $inProgressTask->id;
                $req->requested_by = $firstMemberId;
                $req->reason = 'Currently attending urgent ICU biomedical call.';
                $req->status = ReassignmentStatus::Pending;
                $req->pending_marker = 1;
                $req->save();

                $reqAct = new TaskActivity;
                $reqAct->task_id = $inProgressTask->id;
                $reqAct->actor_id = $firstMemberId;
                $reqAct->event_type = 'reassignment_requested';
                $reqAct->metadata = ['request_id' => $req->id, 'reason' => $req->reason];
                $reqAct->created_at = $now->subMinutes(8);
                $reqAct->save();
            }
        }

        // 6. Sample Notification for existing users
        $allAdmins = User::query()->where('role', Role::Admin->value)->get();
        $sampleTask = Task::query()->first();
        if ($sampleTask) {
            foreach ($allAdmins as $adm) {
                if ($adm->notifications()->count() === 0) {
                    $adm->notify(new TaskEventNotification(
                        eventType: 'task_resolved',
                        message: "Task {$sampleTask->task_no} is ready for review.",
                        taskId: $sampleTask->id,
                        taskNo: $sampleTask->task_no,
                        actionKey: "demo:{$adm->id}"
                    ));
                }
            }
        }

        // 7. Enable Monitor Display with a token if not yet configured
        $settings = app(SettingService::class);
        if (! $settings->get('monitor_token_hash')) {
            $rawToken = bin2hex(random_bytes(24));
            $settings->updateMany([
                'monitor_enabled' => true,
                'monitor_token_hash' => hash('sha256', $rawToken),
                'monitor_token_encrypted' => Crypt::encryptString($rawToken),
            ], $admin);
        }

        $this->command?->info('Demo data seeded across all tables.');
    }
}
