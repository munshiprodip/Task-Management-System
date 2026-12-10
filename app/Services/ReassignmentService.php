<?php

namespace App\Services;

use App\Enums\ReassignmentStatus;
use App\Enums\Role;
use App\Enums\TaskStatus;
use App\Models\ReassignmentRequest;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\Notifications\TaskEventNotification;
use App\Policies\TaskPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReassignmentService
{
    public function __construct(
        private readonly TaskService $taskService,
        private readonly TaskPolicy $policy,
    ) {}

    public function requestReassignment(Task $task, string $reason, User $actor): ReassignmentRequest
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 2000) {
            throw ValidationException::withMessages([
                'reason' => 'Reassignment reason is required and must be 2,000 characters or fewer.',
            ]);
        }

        return DB::transaction(function () use ($task, $reason, $actor) {
            /** @var Task $lockedTask */
            $lockedTask = Task::query()->lockForUpdate()->findOrFail($task->id);

            if (! $this->policy->requestReassignment($actor, $lockedTask)) {
                throw new AuthorizationException('You cannot request reassignment for this task.');
            }

            $existing = ReassignmentRequest::query()
                ->where('task_id', $lockedTask->id)
                ->where('requested_by', $actor->id)
                ->where('pending_marker', 1)
                ->exists();

            if ($existing) {
                throw ValidationException::withMessages([
                    'reason' => 'You already have a pending reassignment request for this task.',
                ]);
            }

            $now = CarbonImmutable::now('UTC');

            try {
                $request = new ReassignmentRequest;
                $request->task_id = $lockedTask->id;
                $request->requested_by = $actor->id;
                $request->reason = $reason;
                $request->status = ReassignmentStatus::Pending;
                $request->pending_marker = 1;
                $request->save();
            } catch (QueryException $e) {
                throw ValidationException::withMessages([
                    'reason' => 'You already have a pending reassignment request for this task.',
                ]);
            }

            $this->taskService->recordActivity($lockedTask->id, $actor->id, 'reassignment_requested', null, null, [
                'request_id' => $request->id,
                'reason' => $reason,
            ], $now);

            $owner = $lockedTask->assigned_by ? User::find($lockedTask->assigned_by) : null;
            if ($owner && $owner->is_active) {
                $owner->notify(new TaskEventNotification(
                    eventType: 'reassignment_requested',
                    message: "{$actor->name} requested reassignment on task {$lockedTask->task_no}.",
                    taskId: $lockedTask->id,
                    taskNo: $lockedTask->task_no,
                    actionKey: "reassign_req:{$request->id}"
                ));
            } elseif ($lockedTask->assigned_by === null) {
                $recipients = User::query()
                    ->where('is_active', true)
                    ->whereIn('role', [Role::Admin->value, Role::Assigner->value])
                    ->where('id', '!=', $actor->id)
                    ->get();

                foreach ($recipients as $recipient) {
                    $recipient->notify(new TaskEventNotification(
                        eventType: 'reassignment_requested',
                        message: "{$actor->name} requested reassignment on task {$lockedTask->task_no}.",
                        taskId: $lockedTask->id,
                        taskNo: $lockedTask->task_no,
                        actionKey: "reassign_req:{$request->id}:{$recipient->id}"
                    ));
                }
            }

            return $request;
        });
    }

    public function approve(ReassignmentRequest $reassignmentRequest, array $replacementStaffIds, ?string $decisionNote, User $actor): ReassignmentRequest
    {
        $replacementStaffIds = array_values(array_unique(array_map('intval', $replacementStaffIds)));
        $decisionNote = $decisionNote !== null ? trim($decisionNote) : null;
        if ($decisionNote === '') {
            $decisionNote = null;
        }

        return DB::transaction(function () use ($reassignmentRequest, $replacementStaffIds, $decisionNote, $actor) {
            /** @var ReassignmentRequest $lockedRequest */
            $lockedRequest = ReassignmentRequest::query()->lockForUpdate()->findOrFail($reassignmentRequest->id);

            /** @var Task $lockedTask */
            $lockedTask = Task::query()->lockForUpdate()->findOrFail($lockedRequest->task_id);

            if (! $this->policy->decideReassignment($actor, $lockedTask)) {
                throw new AuthorizationException('You are not authorized to decide this reassignment request.');
            }

            if ($lockedTask->assigned_by === null && $actor->canAssignTasks()) {
                $lockedTask->assigned_by = $actor->id;
                $lockedTask->save();
            }

            if ($lockedRequest->status !== ReassignmentStatus::Pending || $lockedRequest->pending_marker !== 1) {
                throw ValidationException::withMessages([
                    'decision' => 'This reassignment request has already been decided or withdrawn.',
                ]);
            }

            if (! in_array($lockedTask->status, [TaskStatus::Assigned, TaskStatus::InProgress], true)) {
                throw ValidationException::withMessages([
                    'decision' => 'Reassignment can only be approved while the task is Assigned or In Progress.',
                ]);
            }

            // Validate replacement staff IDs
            if (count($replacementStaffIds) > 0) {
                $validCount = User::query()
                    ->whereIn('id', $replacementStaffIds)
                    ->where('is_active', true)
                    ->count();

                if ($validCount !== count($replacementStaffIds)) {
                    throw ValidationException::withMessages([
                        'replacement_staff_ids' => 'One or more replacement users are invalid or inactive.',
                    ]);
                }
            }

            $otherActiveEligibleCount = $lockedTask->activeAssignments()
                ->where('user_id', '!=', $lockedRequest->requested_by)
                ->whereHas('user', fn ($q) => $q->where('is_active', true))
                ->count();

            $newAdditions = array_filter($replacementStaffIds, fn ($id) => $id !== $lockedRequest->requested_by);

            if ($otherActiveEligibleCount === 0 && count($newAdditions) === 0) {
                throw ValidationException::withMessages([
                    'replacement_staff_ids' => 'A replacement staff member is required because no other active staff remain on this task.',
                ]);
            }

            $now = CarbonImmutable::now('UTC');

            // Remove requester
            /** @var TaskAssignment|null $requesterAssignment */
            $requesterAssignment = $lockedTask->activeAssignments()
                ->where('user_id', $lockedRequest->requested_by)
                ->first();

            if ($requesterAssignment) {
                $requesterAssignment->active_marker = null;
                $requesterAssignment->removed_by = $actor->id;
                $requesterAssignment->removed_at = $now;
                $requesterAssignment->save();
            }

            $addedUsers = [];
            if (count($newAdditions) > 0) {
                $users = User::query()->whereIn('id', $newAdditions)->get()->keyBy('id');
                foreach ($newAdditions as $addId) {
                    if (! $lockedTask->activeAssignments()->where('user_id', $addId)->exists()) {
                        $this->taskService->createAssignmentRow($lockedTask->id, $addId, $actor->id, $now);
                        $addedUser = $users->get($addId);
                        if ($addedUser) {
                            $addedUsers[] = $addedUser;
                            $addedUser->notify(new TaskEventNotification(
                                eventType: 'task_assigned',
                                message: "You have been assigned to task {$lockedTask->task_no}.",
                                taskId: $lockedTask->id,
                                taskNo: $lockedTask->task_no,
                                actionKey: "reassign_add:{$lockedRequest->id}:{$addedUser->id}"
                            ));
                        }
                    }
                }
            }

            $lockedRequest->status = ReassignmentStatus::Approved;
            $lockedRequest->pending_marker = null;
            $lockedRequest->decided_by = $actor->id;
            $lockedRequest->decided_at = $now;
            $lockedRequest->decision_note = $decisionNote;
            $lockedRequest->save();

            $lockedTask->lock_version++;
            $lockedTask->save();

            $requester = User::find($lockedRequest->requested_by);
            $this->taskService->recordActivity($lockedTask->id, $actor->id, 'reassignment_approved', null, null, [
                'request_id' => $lockedRequest->id,
                'removed_user_id' => $lockedRequest->requested_by,
                'removed_user_name' => $requester?->name,
                'added_user_ids' => array_map(fn ($u) => $u->id, $addedUsers),
                'added_user_names' => array_map(fn ($u) => $u->name, $addedUsers),
                'note' => $decisionNote,
            ], $now);

            if ($requester && $requester->is_active) {
                $requester->notify(new TaskEventNotification(
                    eventType: 'reassignment_approved',
                    message: "Your reassignment request for task {$lockedTask->task_no} was approved and your assignment was removed.",
                    taskId: $lockedTask->id,
                    taskNo: $lockedTask->task_no,
                    actionKey: "reassign_approved:{$lockedRequest->id}"
                ));
            }

            return $lockedRequest;
        });
    }

    public function reject(ReassignmentRequest $reassignmentRequest, string $reason, User $actor): ReassignmentRequest
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'decision_note' => 'A rejection reason is required.',
            ]);
        }

        return DB::transaction(function () use ($reassignmentRequest, $reason, $actor) {
            /** @var ReassignmentRequest $lockedRequest */
            $lockedRequest = ReassignmentRequest::query()->lockForUpdate()->findOrFail($reassignmentRequest->id);

            /** @var Task $lockedTask */
            $lockedTask = Task::query()->lockForUpdate()->findOrFail($lockedRequest->task_id);

            if (! $this->policy->decideReassignment($actor, $lockedTask)) {
                throw new AuthorizationException('You are not authorized to decide this reassignment request.');
            }

            if ($lockedTask->assigned_by === null && $actor->canAssignTasks()) {
                $lockedTask->assigned_by = $actor->id;
                $lockedTask->save();
            }

            if ($lockedRequest->status !== ReassignmentStatus::Pending || $lockedRequest->pending_marker !== 1) {
                throw ValidationException::withMessages([
                    'decision' => 'This reassignment request has already been decided or withdrawn.',
                ]);
            }

            $now = CarbonImmutable::now('UTC');

            $lockedRequest->status = ReassignmentStatus::Rejected;
            $lockedRequest->pending_marker = null;
            $lockedRequest->decided_by = $actor->id;
            $lockedRequest->decided_at = $now;
            $lockedRequest->decision_note = $reason;
            $lockedRequest->save();

            $requester = User::find($lockedRequest->requested_by);
            $this->taskService->recordActivity($lockedTask->id, $actor->id, 'reassignment_rejected', null, null, [
                'request_id' => $lockedRequest->id,
                'requested_by_name' => $requester?->name,
                'reason' => $reason,
            ], $now);

            if ($requester && $requester->is_active) {
                $requester->notify(new TaskEventNotification(
                    eventType: 'reassignment_rejected',
                    message: "Your reassignment request for task {$lockedTask->task_no} was declined.",
                    taskId: $lockedTask->id,
                    taskNo: $lockedTask->task_no,
                    actionKey: "reassign_rejected:{$lockedRequest->id}"
                ));
            }

            return $lockedRequest;
        });
    }
}
