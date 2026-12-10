<?php

namespace App\Services;

use App\Enums\CommentKind;
use App\Enums\ReassignmentStatus;
use App\Enums\RequestSource;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\ReassignmentRequest;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskAssignment;
use App\Models\TaskAttachment;
use App\Models\TaskCategory;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\TaskEventNotification;
use App\Policies\TaskPolicy;
use App\Support\DateHelper;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TaskService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly AttachmentService $attachments,
        private readonly TaskPolicy $policy,
    ) {}

    public function createTask(array $data, User $actor, array $uploadedFiles = [], ?string $creationToken = null): Task
    {
        if (! $this->policy->create($actor)) {
            throw new AuthorizationException('You are not authorized to create tasks.');
        }

        $normalized = $this->normalizeCreatePayload($data);
        $payloadHash = hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));

        if ($creationToken !== null && $creationToken !== '') {
            $existing = Task::query()->where('creation_token', $creationToken)->first();
            if ($existing) {
                if ($existing->created_by === $actor->id && $existing->creation_payload_hash === $payloadHash) {
                    return $existing;
                }

                throw ValidationException::withMessages([
                    'form' => 'This submission token has already been used for a different request. Please refresh the form.',
                ]);
            }
        }

        $staffIds = $normalized['staff_ids'];
        if (! $actor->canAssignTasks() && count($staffIds) > 0) {
            throw new AuthorizationException('You are not authorized to assign users to tasks.');
        }

        $this->validateMastersAndStaff(
            $normalized['category_id'],
            $normalized['department_id'],
            $staffIds
        );

        $storedFiles = [];

        try {
            $task = DB::transaction(function () use ($normalized, $actor, $staffIds, $creationToken, $payloadHash, $uploadedFiles, &$storedFiles) {
                $now = CarbonImmutable::now('UTC');
                $status = count($staffIds) > 0 ? TaskStatus::Assigned : TaskStatus::Open;

                $task = new Task;
                $task->task_no = 'TMP-'.Str::uuid()->toString();
                $task->creation_token = $creationToken ?: null;
                $task->creation_payload_hash = $creationToken ? $payloadHash : null;
                $task->category_id = $normalized['category_id'];
                $task->department_id = $normalized['department_id'];
                $task->requester_name = $normalized['requester_name'];
                $task->requester_contact = $normalized['requester_contact'];
                $task->request_source = RequestSource::from($normalized['request_source']);
                $task->title = $normalized['title'];
                $task->description = $normalized['description'];
                $task->status = $status;
                $task->lock_version = 0;
                $task->created_by = $actor->id;
                $task->assigned_by = $actor->canAssignTasks() ? $actor->id : null;
                $task->save();

                $task->task_no = $this->buildTaskNumber($task->id, $now);
                $task->save();

                $this->recordActivity($task->id, $actor->id, 'created', null, $status->value, [
                    'task_no' => $task->task_no,
                    'source' => $task->request_source->value,
                ], $now);

                if (count($staffIds) > 0) {
                    $staffUsers = User::query()->whereIn('id', $staffIds)->get()->keyBy('id');
                    foreach ($staffIds as $staffId) {
                        $this->createAssignmentRow($task->id, $staffId, $actor->id, $now);
                        $staffUser = $staffUsers->get($staffId);
                        if ($staffUser) {
                            $this->recordActivity($task->id, $actor->id, 'assignment_added', null, null, [
                                'user_id' => $staffUser->id,
                                'user_name' => $staffUser->name,
                            ], $now);

                            $staffUser->notify(new TaskEventNotification(
                                eventType: 'task_assigned',
                                message: "You have been assigned to task {$task->task_no}.",
                                taskId: $task->id,
                                taskNo: $task->task_no,
                                actionKey: "assigned:{$task->id}:{$staffUser->id}:0"
                            ));
                        }
                    }
                }

                if (count($uploadedFiles) > 0) {
                    $storedFiles = $this->attachments->storeTaskImages($task->id, $uploadedFiles);
                    foreach ($storedFiles as $fileMeta) {
                        $attachment = $this->createAttachmentRow($task->id, $actor->id, $fileMeta, $now);
                        $this->recordActivity($task->id, $actor->id, 'attachment_added', null, null, [
                            'attachment_id' => $attachment->id,
                            'original_name' => $attachment->original_name,
                        ], $now);
                    }
                }

                if ($task->assigned_by === null) {
                    $this->notifyAssignersAndAdmins(
                        $task,
                        'task_unassigned_created',
                        "New task {$task->task_no} created by {$actor->name} requires assignment.",
                        "unassigned_created:{$task->id}",
                        $actor->id
                    );
                }

                return $task;
            });

            return $task;
        } catch (\Throwable $e) {
            if (count($storedFiles) > 0) {
                $this->attachments->cleanupPaths(array_column($storedFiles, 'path'));
            }
            throw $e;
        }
    }

    public function updateDetails(Task $task, array $data, int $expectedLockVersion, User $actor): Task
    {
        return DB::transaction(function () use ($task, $data, $expectedLockVersion, $actor) {
            $locked = $this->lockAndCheckVersion($task->id, $expectedLockVersion);

            if (! $this->policy->update($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to edit this task.');
            }

            $categoryId = (int) $data['category_id'];
            $departmentId = (int) $data['department_id'];

            $this->validateMastersForEdit($locked, $categoryId, $departmentId);

            $changes = [];
            $fields = [
                'category_id' => $categoryId,
                'department_id' => $departmentId,
                'requester_name' => $this->nullableTrim($data['requester_name'] ?? null),
                'requester_contact' => $this->nullableTrim($data['requester_contact'] ?? null),
                'request_source' => RequestSource::from($data['request_source']),
                'title' => trim((string) $data['title']),
                'description' => $this->nullableTrim($data['description'] ?? null),
            ];

            foreach ($fields as $key => $newVal) {
                $oldVal = $locked->{$key};
                $oldCmp = $oldVal instanceof \BackedEnum ? $oldVal->value : $oldVal;
                $newCmp = $newVal instanceof \BackedEnum ? $newVal->value : $newVal;
                if ($oldCmp !== $newCmp) {
                    $changes[$key] = ['from' => $oldCmp, 'to' => $newCmp];
                    $locked->{$key} = $newVal;
                }
            }

            if ($locked->assigned_by === null && $actor->canAssignTasks()) {
                $locked->assigned_by = $actor->id;
            }

            if (count($changes) > 0 || $locked->isDirty('assigned_by')) {
                $locked->lock_version++;
                $locked->save();

                if (count($changes) > 0) {
                    $this->recordActivity($locked->id, $actor->id, 'details_updated', null, null, [
                        'changes' => $changes,
                    ], CarbonImmutable::now('UTC'));
                }
            }

            return $locked;
        });
    }

    public function syncAssignments(Task $task, array $staffIds, int $expectedLockVersion, User $actor): Task
    {
        $staffIds = array_values(array_unique(array_map('intval', $staffIds)));

        return DB::transaction(function () use ($task, $staffIds, $expectedLockVersion, $actor) {
            $locked = $this->lockAndCheckVersion($task->id, $expectedLockVersion);

            if (! $this->policy->manageAssignments($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to manage assignments for this task.');
            }

            $this->validateStaffIds($staffIds);

            if ($locked->assigned_by === null && $actor->canAssignTasks()) {
                $locked->assigned_by = $actor->id;
                $locked->save();
            }

            if ($locked->status === TaskStatus::InProgress && count($staffIds) === 0) {
                throw ValidationException::withMessages([
                    'staff_ids' => 'An In Progress task cannot have zero active staff. Provide a replacement in the same operation.',
                ]);
            }

            $now = CarbonImmutable::now('UTC');
            $currentActive = $locked->activeAssignments()->get()->keyBy('user_id');
            $currentIds = $currentActive->keys()->map(fn ($id) => (int) $id)->all();

            $toRemove = array_values(array_diff($currentIds, $staffIds));
            $toAdd = array_values(array_diff($staffIds, $currentIds));

            if (count($toRemove) === 0 && count($toAdd) === 0) {
                return $locked;
            }

            $users = User::query()->whereIn('id', array_merge($toRemove, $toAdd))->get()->keyBy('id');

            foreach ($toRemove as $removeId) {
                /** @var TaskAssignment $assignment */
                $assignment = $currentActive->get($removeId);
                $assignment->active_marker = null;
                $assignment->removed_by = $actor->id;
                $assignment->removed_at = $now;
                $assignment->save();

                $this->withdrawPendingReassignmentsForUser($locked->id, $removeId, 'Withdrawn: staff removed from task', $now);

                $removedUser = $users->get($removeId);
                $this->recordActivity($locked->id, $actor->id, 'assignment_removed', null, null, [
                    'user_id' => $removeId,
                    'user_name' => $removedUser?->name,
                ], $now);

                if ($removedUser) {
                    $removedUser->notify(new TaskEventNotification(
                        eventType: 'assignment_removed',
                        message: "Your assignment to task {$locked->task_no} was removed.",
                        taskId: $locked->id,
                        taskNo: $locked->task_no,
                        actionKey: "removed:{$locked->id}:{$removedUser->id}:{$locked->lock_version}"
                    ));
                }
            }

            foreach ($toAdd as $addId) {
                $this->createAssignmentRow($locked->id, $addId, $actor->id, $now);
                $addedUser = $users->get($addId);
                $this->recordActivity($locked->id, $actor->id, 'assignment_added', null, null, [
                    'user_id' => $addId,
                    'user_name' => $addedUser?->name,
                ], $now);

                if ($addedUser) {
                    $addedUser->notify(new TaskEventNotification(
                        eventType: 'task_assigned',
                        message: "You have been assigned to task {$locked->task_no}.",
                        taskId: $locked->id,
                        taskNo: $locked->task_no,
                        actionKey: "assigned:{$locked->id}:{$addedUser->id}:{$locked->lock_version}"
                    ));
                }
            }

            $oldStatus = $locked->status;
            $newStatus = $oldStatus;

            if ($oldStatus === TaskStatus::Open && count($staffIds) > 0) {
                $newStatus = TaskStatus::Assigned;
            } elseif ($oldStatus === TaskStatus::Assigned && count($staffIds) === 0) {
                $newStatus = TaskStatus::Open;
            }

            if ($newStatus !== $oldStatus) {
                $locked->status = $newStatus;
                $this->recordActivity($locked->id, $actor->id, 'status_changed', $oldStatus->value, $newStatus->value, [], $now);
            }

            $locked->lock_version++;
            $locked->save();

            return $locked;
        });
    }

    public function startWork(Task $task, int $expectedLockVersion, User $actor): Task
    {
        return DB::transaction(function () use ($task, $expectedLockVersion, $actor) {
            $locked = $this->lockAndCheckVersion($task->id, $expectedLockVersion);

            if (! $this->policy->start($actor, $locked)) {
                throw new AuthorizationException('You cannot start this task.');
            }

            $now = CarbonImmutable::now('UTC');
            $from = $locked->status->value;
            $locked->status = TaskStatus::InProgress;
            $locked->lock_version++;
            $locked->save();

            $this->recordActivity($locked->id, $actor->id, 'started', $from, TaskStatus::InProgress->value, [], $now);

            return $locked;
        });
    }

    public function resolveTask(Task $task, string $note, int $expectedLockVersion, User $actor): Task
    {
        $note = trim($note);
        if ($note === '') {
            throw ValidationException::withMessages(['note' => 'A resolution note is required.']);
        }

        return DB::transaction(function () use ($task, $note, $expectedLockVersion, $actor) {
            $locked = $this->lockAndCheckVersion($task->id, $expectedLockVersion);

            if (! $this->policy->resolve($actor, $locked)) {
                throw new AuthorizationException('You cannot resolve this task.');
            }

            $now = CarbonImmutable::now('UTC');
            $from = $locked->status->value;
            $locked->status = TaskStatus::Resolved;
            $locked->resolved_by = $actor->id;
            $locked->resolved_at = $now;
            $locked->lock_version++;
            $locked->save();

            $comment = $this->createCommentRow($locked->id, $actor->id, CommentKind::Resolution, $note, $now);

            $this->withdrawAllPendingReassignments($locked->id, 'Withdrawn: task resolved', $now);

            $this->recordActivity($locked->id, $actor->id, 'resolved', $from, TaskStatus::Resolved->value, [
                'comment_id' => $comment->id,
            ], $now);

            $owner = $locked->assigned_by ? User::find($locked->assigned_by) : null;
            if ($owner && $owner->is_active) {
                $owner->notify(new TaskEventNotification(
                    eventType: 'task_resolved',
                    message: "Task {$locked->task_no} was resolved by {$actor->name} and awaits verification.",
                    taskId: $locked->id,
                    taskNo: $locked->task_no,
                    actionKey: "resolved:{$locked->id}:{$locked->lock_version}"
                ));
            } elseif ($locked->assigned_by === null) {
                $this->notifyAssignersAndAdmins(
                    $locked,
                    'task_resolved',
                    "Task {$locked->task_no} was resolved by {$actor->name} and awaits verification.",
                    "resolved:{$locked->id}:{$locked->lock_version}",
                    $actor->id
                );
            }

            return $locked;
        });
    }

    public function completeTask(Task $task, ?string $note, int $expectedLockVersion, User $actor): Task
    {
        $note = $this->nullableTrim($note);

        return DB::transaction(function () use ($task, $note, $expectedLockVersion, $actor) {
            $locked = $this->lockAndCheckVersion($task->id, $expectedLockVersion);

            if (! $this->policy->complete($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to complete this task.');
            }

            $now = CarbonImmutable::now('UTC');
            $from = $locked->status->value;
            if ($locked->assigned_by === null && $actor->canAssignTasks()) {
                $locked->assigned_by = $actor->id;
            }
            $locked->status = TaskStatus::Completed;
            $locked->completed_by = $actor->id;
            $locked->completed_at = $now;
            $locked->lock_version++;
            $locked->save();

            $meta = [];
            if ($note !== null) {
                $comment = $this->createCommentRow($locked->id, $actor->id, CommentKind::Verification, $note, $now);
                $meta['comment_id'] = $comment->id;
            }

            $this->recordActivity($locked->id, $actor->id, 'completed', $from, TaskStatus::Completed->value, $meta, $now);

            $this->notifyActiveMembers(
                $locked,
                'task_completed',
                "Task {$locked->task_no} has been verified and completed.",
                "completed:{$locked->id}:{$locked->lock_version}"
            );

            return $locked;
        });
    }

    public function returnToWork(Task $task, string $reason, array $replacementStaffIds, int $expectedLockVersion, User $actor): Task
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A return reason is required.']);
        }

        $replacementStaffIds = array_values(array_unique(array_map('intval', $replacementStaffIds)));

        return DB::transaction(function () use ($task, $reason, $replacementStaffIds, $expectedLockVersion, $actor) {
            $locked = $this->lockAndCheckVersion($task->id, $expectedLockVersion);

            if (! $this->policy->returnToWork($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to return this task.');
            }

            $now = CarbonImmutable::now('UTC');
            $this->ensureActiveEligibleStaffOnReopenOrReturn($locked, $replacementStaffIds, $actor, $now);

            $from = $locked->status->value;
            if ($locked->assigned_by === null && $actor->canAssignTasks()) {
                $locked->assigned_by = $actor->id;
            }
            $locked->status = TaskStatus::InProgress;
            $locked->resolved_by = null;
            $locked->resolved_at = null;
            $locked->lock_version++;
            $locked->save();

            $comment = $this->createCommentRow($locked->id, $actor->id, CommentKind::Return, $reason, $now);
            $this->recordActivity($locked->id, $actor->id, 'returned', $from, TaskStatus::InProgress->value, [
                'comment_id' => $comment->id,
            ], $now);

            $this->notifyActiveMembers(
                $locked,
                'task_returned',
                "Task {$locked->task_no} was returned to work by {$actor->name}.",
                "returned:{$locked->id}:{$locked->lock_version}"
            );

            return $locked;
        });
    }

    public function reopenTask(Task $task, string $reason, array $replacementStaffIds, int $expectedLockVersion, User $actor): Task
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reopen reason is required.']);
        }

        $replacementStaffIds = array_values(array_unique(array_map('intval', $replacementStaffIds)));

        return DB::transaction(function () use ($task, $reason, $replacementStaffIds, $expectedLockVersion, $actor) {
            $locked = $this->lockAndCheckVersion($task->id, $expectedLockVersion);

            if (! $this->policy->reopen($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to reopen this task.');
            }

            $now = CarbonImmutable::now('UTC');
            $this->ensureActiveEligibleStaffOnReopenOrReturn($locked, $replacementStaffIds, $actor, $now);

            $from = $locked->status->value;
            if ($locked->assigned_by === null && $actor->canAssignTasks()) {
                $locked->assigned_by = $actor->id;
            }
            $locked->status = TaskStatus::InProgress;
            $locked->resolved_by = null;
            $locked->resolved_at = null;
            $locked->completed_by = null;
            $locked->completed_at = null;
            $locked->lock_version++;
            $locked->save();

            $comment = $this->createCommentRow($locked->id, $actor->id, CommentKind::Reopen, $reason, $now);
            $this->recordActivity($locked->id, $actor->id, 'reopened', $from, TaskStatus::InProgress->value, [
                'comment_id' => $comment->id,
            ], $now);

            $this->notifyActiveMembers(
                $locked,
                'task_reopened',
                "Task {$locked->task_no} was reopened by {$actor->name}.",
                "reopened:{$locked->id}:{$locked->lock_version}"
            );

            return $locked;
        });
    }

    public function cancelTask(Task $task, string $reason, int $expectedLockVersion, User $actor): Task
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A cancellation reason is required.']);
        }

        return DB::transaction(function () use ($task, $reason, $expectedLockVersion, $actor) {
            $locked = $this->lockAndCheckVersion($task->id, $expectedLockVersion);

            if (! $this->policy->cancel($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to cancel this task.');
            }

            $now = CarbonImmutable::now('UTC');
            $from = $locked->status->value;
            if ($locked->assigned_by === null && $actor->canAssignTasks()) {
                $locked->assigned_by = $actor->id;
            }
            $locked->status = TaskStatus::Cancelled;
            $locked->lock_version++;
            $locked->save();

            $comment = $this->createCommentRow($locked->id, $actor->id, CommentKind::Cancellation, $reason, $now);
            $this->withdrawAllPendingReassignments($locked->id, 'Withdrawn: task cancelled', $now);

            $this->recordActivity($locked->id, $actor->id, 'cancelled', $from, TaskStatus::Cancelled->value, [
                'comment_id' => $comment->id,
            ], $now);

            $this->notifyActiveMembers(
                $locked,
                'task_cancelled',
                "Task {$locked->task_no} was cancelled by {$actor->name}.",
                "cancelled:{$locked->id}:{$locked->lock_version}"
            );

            return $locked;
        });
    }

    public function transferOwnership(Task $task, User $newOwner, string $reason, int $expectedLockVersion, User $actor): Task
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'An ownership transfer reason is required.']);
        }

        if (! $newOwner->is_active || ! $newOwner->canAssignTasks()) {
            throw ValidationException::withMessages(['new_owner_id' => 'New owner must be an active assigner or administrator.']);
        }

        return DB::transaction(function () use ($task, $newOwner, $reason, $expectedLockVersion, $actor) {
            $locked = $this->lockAndCheckVersion($task->id, $expectedLockVersion);

            if (! $this->policy->transferOwnership($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to transfer ownership of this task.');
            }

            if ($locked->assigned_by === $newOwner->id) {
                return $locked;
            }

            $now = CarbonImmutable::now('UTC');
            $oldOwner = User::find($locked->assigned_by);

            $locked->assigned_by = $newOwner->id;
            $locked->lock_version++;
            $locked->save();

            $this->recordActivity($locked->id, $actor->id, 'ownership_transferred', null, null, [
                'from_user_id' => $oldOwner?->id,
                'from_user_name' => $oldOwner?->name,
                'to_user_id' => $newOwner->id,
                'to_user_name' => $newOwner->name,
                'reason' => $reason,
            ], $now);

            $newOwner->notify(new TaskEventNotification(
                eventType: 'ownership_transferred',
                message: "Ownership of task {$locked->task_no} (status: {$locked->status->label()}) was transferred to you.",
                taskId: $locked->id,
                taskNo: $locked->task_no,
                actionKey: "ownership:{$locked->id}:{$locked->lock_version}"
            ));

            return $locked;
        });
    }

    public function claimTask(Task $task, User $actor): Task
    {
        if (! $this->policy->claim($actor)) {
            throw new AuthorizationException('You are not authorized to pick tasks from the queue.');
        }

        return DB::transaction(function () use ($task, $actor) {
            /** @var User|null $lockedActor */
            $lockedActor = User::query()->lockForUpdate()->find($actor->id);
            if (! $lockedActor || ! $lockedActor->is_active) {
                throw new AuthorizationException('Your account is inactive.');
            }

            /** @var Task|null $locked */
            $locked = Task::query()->lockForUpdate()->find($task->id);
            if (! $locked || $locked->status !== TaskStatus::Open || $locked->activeAssignments()->exists()) {
                throw ValidationException::withMessages([
                    'claim' => 'This task is no longer available in the queue.',
                ]);
            }

            $affected = Task::query()
                ->where('id', $locked->id)
                ->where('status', TaskStatus::Open->value)
                ->where('lock_version', $locked->lock_version)
                ->update([
                    'status' => TaskStatus::Assigned->value,
                    'lock_version' => $locked->lock_version + 1,
                    'updated_at' => CarbonImmutable::now('UTC'),
                ]);

            if ($affected !== 1) {
                throw ValidationException::withMessages([
                    'claim' => 'This task was just claimed or updated by someone else.',
                ]);
            }

            $locked->refresh();
            $now = CarbonImmutable::now('UTC');

            $this->createAssignmentRow($locked->id, $lockedActor->id, $lockedActor->id, $now);

            $this->recordActivity($locked->id, $lockedActor->id, 'task_claimed', TaskStatus::Open->value, TaskStatus::Assigned->value, [
                'user_id' => $lockedActor->id,
                'user_name' => $lockedActor->name,
            ], $now);

            $owner = $locked->assigned_by ? User::find($locked->assigned_by) : null;
            if ($owner && $owner->is_active && $owner->id !== $lockedActor->id) {
                $owner->notify(new TaskEventNotification(
                    eventType: 'task_claimed',
                    message: "{$lockedActor->name} picked task {$locked->task_no} from the queue.",
                    taskId: $locked->id,
                    taskNo: $locked->task_no,
                    actionKey: "claimed:{$locked->id}:{$locked->lock_version}"
                ));
            }

            return $locked;
        });
    }

    public function addCommentAndAttachments(Task $task, ?string $body, array $uploadedFiles, User $actor): void
    {
        $body = $this->nullableTrim($body);
        if ($body === null && count($uploadedFiles) === 0) {
            throw ValidationException::withMessages([
                'comment' => 'Please enter a comment or attach at least one photo.',
            ]);
        }

        if ($body !== null && mb_strlen($body) > 10000) {
            throw ValidationException::withMessages([
                'comment' => 'Comment may not exceed 10,000 characters.',
            ]);
        }

        $storedFiles = [];

        try {
            DB::transaction(function () use ($task, $body, $uploadedFiles, $actor, &$storedFiles) {
                $locked = Task::query()->lockForUpdate()->findOrFail($task->id);

                if (! $this->policy->comment($actor, $locked)) {
                    throw new AuthorizationException('You are not authorized to comment or upload photos on this task.');
                }

                $now = CarbonImmutable::now('UTC');

                if ($body !== null) {
                    $comment = $this->createCommentRow($locked->id, $actor->id, CommentKind::Comment, $body, $now);
                    $this->recordActivity($locked->id, $actor->id, 'comment_added', null, null, [
                        'comment_id' => $comment->id,
                    ], $now);
                }

                if (count($uploadedFiles) > 0) {
                    $storedFiles = $this->attachments->storeTaskImages($locked->id, $uploadedFiles);
                    foreach ($storedFiles as $fileMeta) {
                        $attachment = $this->createAttachmentRow($locked->id, $actor->id, $fileMeta, $now);
                        $this->recordActivity($locked->id, $actor->id, 'attachment_added', null, null, [
                            'attachment_id' => $attachment->id,
                            'original_name' => $attachment->original_name,
                        ], $now);
                    }
                }
            });
        } catch (\Throwable $e) {
            if (count($storedFiles) > 0) {
                $this->attachments->cleanupPaths(array_column($storedFiles, 'path'));
            }
            throw $e;
        }
    }

    public function buildTaskNumber(int $taskId, CarbonImmutable $utcNow): string
    {
        $prefix = (string) $this->settings->get('task_prefix', config('tms.default_task_prefix', 'TSK'));
        $localDate = DateHelper::toLocal($utcNow)->format('ymd');

        return sprintf('%s-%s-%06d', $prefix, $localDate, $taskId);
    }

    public function createAssignmentRow(int $taskId, int $userId, int $assignedById, CarbonImmutable $now): TaskAssignment
    {
        $assignment = new TaskAssignment;
        $assignment->task_id = $taskId;
        $assignment->user_id = $userId;
        $assignment->assigned_by = $assignedById;
        $assignment->assigned_at = $now;
        $assignment->active_marker = 1;
        $assignment->save();

        return $assignment;
    }

    public function recordActivity(
        int $taskId,
        ?int $actorId,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        array $metadata,
        CarbonImmutable $now
    ): TaskActivity {
        $activity = new TaskActivity;
        $activity->task_id = $taskId;
        $activity->actor_id = $actorId;
        $activity->event_type = $eventType;
        $activity->from_status = $fromStatus;
        $activity->to_status = $toStatus;
        $activity->metadata = $metadata;
        $activity->created_at = $now;
        $activity->save();

        return $activity;
    }

    private function lockAndCheckVersion(int $taskId, int $expectedLockVersion): Task
    {
        /** @var Task $locked */
        $locked = Task::query()->lockForUpdate()->findOrFail($taskId);

        if ($locked->lock_version !== $expectedLockVersion) {
            throw ValidationException::withMessages([
                'conflict' => 'This task was updated by someone else. Please refresh the page and try again.',
            ]);
        }

        return $locked;
    }

    private function ensureActiveEligibleStaffOnReopenOrReturn(Task $locked, array $replacementStaffIds, User $actor, CarbonImmutable $now): void
    {
        if (count($replacementStaffIds) > 0) {
            $this->validateStaffIds($replacementStaffIds);
            $users = User::query()->whereIn('id', $replacementStaffIds)->get()->keyBy('id');
            foreach ($replacementStaffIds as $staffId) {
                if (! $locked->activeAssignments()->where('user_id', $staffId)->exists()) {
                    $this->createAssignmentRow($locked->id, $staffId, $actor->id, $now);
                    $this->recordActivity($locked->id, $actor->id, 'assignment_added', null, null, [
                        'user_id' => $staffId,
                        'user_name' => $users->get($staffId)?->name,
                    ], $now);
                }
            }
        }

        $eligibleCount = $locked->activeAssignments()
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->count();

        if ($eligibleCount === 0) {
            throw ValidationException::withMessages([
                'replacement_staff_ids' => 'At least one active staff member is required to return or reopen this task.',
            ]);
        }
    }

    private function withdrawAllPendingReassignments(int $taskId, string $note, CarbonImmutable $now): void
    {
        ReassignmentRequest::query()
            ->where('task_id', $taskId)
            ->where('pending_marker', 1)
            ->update([
                'status' => ReassignmentStatus::Withdrawn->value,
                'pending_marker' => null,
                'decided_at' => $now,
                'decision_note' => $note,
                'updated_at' => $now,
            ]);
    }

    private function withdrawPendingReassignmentsForUser(int $taskId, int $userId, string $note, CarbonImmutable $now): void
    {
        ReassignmentRequest::query()
            ->where('task_id', $taskId)
            ->where('requested_by', $userId)
            ->where('pending_marker', 1)
            ->update([
                'status' => ReassignmentStatus::Withdrawn->value,
                'pending_marker' => null,
                'decided_at' => $now,
                'decision_note' => $note,
                'updated_at' => $now,
            ]);
    }

    private function notifyAssignersAndAdmins(Task $task, string $eventType, string $message, string $actionKey, ?int $excludeUserId = null): void
    {
        $recipients = User::query()
            ->where('is_active', true)
            ->whereIn('role', [Role::Admin->value, Role::Assigner->value])
            ->when($excludeUserId !== null, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->get();

        foreach ($recipients as $recipient) {
            $recipient->notify(new TaskEventNotification(
                eventType: $eventType,
                message: $message,
                taskId: $task->id,
                taskNo: $task->task_no,
                actionKey: "{$actionKey}:{$recipient->id}"
            ));
        }
    }

    private function notifyActiveMembers(Task $task, string $eventType, string $message, string $actionKey): void
    {
        $members = User::query()
            ->whereIn('id', $task->activeAssignments()->pluck('user_id'))
            ->where('is_active', true)
            ->get();

        foreach ($members as $member) {
            $member->notify(new TaskEventNotification(
                eventType: $eventType,
                message: $message,
                taskId: $task->id,
                taskNo: $task->task_no,
                actionKey: "{$actionKey}:{$member->id}"
            ));
        }
    }

    private function createCommentRow(int $taskId, int $userId, CommentKind $kind, string $body, CarbonImmutable $now): TaskComment
    {
        $comment = new TaskComment;
        $comment->task_id = $taskId;
        $comment->user_id = $userId;
        $comment->kind = $kind;
        $comment->body = $body;
        $comment->created_at = $now;
        $comment->save();

        return $comment;
    }

    private function createAttachmentRow(int $taskId, int $userId, array $meta, CarbonImmutable $now): TaskAttachment
    {
        $attachment = new TaskAttachment;
        $attachment->task_id = $taskId;
        $attachment->uploaded_by = $userId;
        $attachment->disk = $meta['disk'];
        $attachment->path = $meta['path'];
        $attachment->original_name = $meta['original_name'];
        $attachment->mime_type = $meta['mime_type'];
        $attachment->size_bytes = $meta['size_bytes'];
        $attachment->sha256 = $meta['sha256'];
        $attachment->created_at = $now;
        $attachment->save();

        return $attachment;
    }

    private function normalizeCreatePayload(array $data): array
    {
        $staffIds = array_values(array_unique(array_map('intval', $data['staff_ids'] ?? [])));
        sort($staffIds);

        return [
            'category_id' => (int) ($data['category_id'] ?? 0),
            'department_id' => (int) ($data['department_id'] ?? 0),
            'requester_name' => $this->nullableTrim($data['requester_name'] ?? null),
            'requester_contact' => $this->nullableTrim($data['requester_contact'] ?? null),
            'request_source' => (string) ($data['request_source'] ?? ''),
            'title' => trim((string) ($data['title'] ?? '')),
            'description' => $this->nullableTrim($data['description'] ?? null),
            'staff_ids' => $staffIds,
        ];
    }

    private function validateMastersAndStaff(int $categoryId, int $departmentId, array $staffIds): void
    {
        if (! TaskCategory::query()->where('id', $categoryId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['category_id' => 'Selected category is invalid or inactive.']);
        }

        if (! Department::query()->where('id', $departmentId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['department_id' => 'Selected department is invalid or inactive.']);
        }

        $this->validateStaffIds($staffIds);
    }

    private function validateMastersForEdit(Task $task, int $categoryId, int $departmentId): void
    {
        if ($categoryId !== $task->category_id && ! TaskCategory::query()->where('id', $categoryId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['category_id' => 'Selected category is invalid or inactive.']);
        }

        if ($departmentId !== $task->department_id && ! Department::query()->where('id', $departmentId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['department_id' => 'Selected department is invalid or inactive.']);
        }
    }

    private function validateStaffIds(array $staffIds): void
    {
        if (count($staffIds) === 0) {
            return;
        }

        $validCount = User::query()
            ->whereIn('id', $staffIds)
            ->where('is_active', true)
            ->count();

        if ($validCount !== count($staffIds)) {
            throw ValidationException::withMessages([
                'staff_ids' => 'One or more selected staff members are inactive or not eligible.',
            ]);
        }
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
