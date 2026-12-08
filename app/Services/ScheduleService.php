<?php

namespace App\Services;

use App\Enums\RequestSource;
use App\Enums\Role;
use App\Enums\ScheduleFrequency;
use App\Enums\ScheduleState;
use App\Enums\TaskStatus;
use App\Models\Department;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\TaskSchedule;
use App\Models\TaskScheduleAssignment;
use App\Models\User;
use App\Notifications\TaskEventNotification;
use App\Policies\TaskSchedulePolicy;
use App\Support\DateHelper;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ScheduleService
{
    public function __construct(
        private readonly RecurrenceCalculator $calculator,
        private readonly TaskService $taskService,
        private readonly TaskSchedulePolicy $policy,
    ) {}

    public function createSchedule(array $data, User $actor): TaskSchedule
    {
        if (! $this->policy->create($actor)) {
            throw new AuthorizationException('You are not authorized to create schedules.');
        }

        $staffIds = array_values(array_unique(array_map('intval', $data['staff_ids'] ?? [])));
        $this->validateMastersAndStaff(
            (int) $data['category_id'],
            (int) $data['department_id'],
            $staffIds
        );

        $firstRunUtc = DateHelper::localToUtc($data['first_run_local'])->second(0);
        $nowMinute = CarbonImmutable::now('UTC')->second(0);

        if ($firstRunUtc->lessThan($nowMinute)) {
            throw ValidationException::withMessages([
                'first_run_local' => 'First occurrence must be in the current minute or future.',
            ]);
        }

        $endDate = ! empty($data['end_date']) ? CarbonImmutable::parse($data['end_date']) : null;
        if ($endDate && $endDate->format('Y-m-d') < DateHelper::toLocal($firstRunUtc)->format('Y-m-d')) {
            throw ValidationException::withMessages([
                'end_date' => 'End date must be on or after the first occurrence date.',
            ]);
        }

        $frequency = ScheduleFrequency::from($data['frequency']);

        return DB::transaction(function () use ($data, $actor, $staffIds, $firstRunUtc, $endDate, $frequency) {
            $now = CarbonImmutable::now('UTC');

            $schedule = new TaskSchedule;
            $schedule->owner_id = $actor->id;
            $schedule->created_by = $actor->id;
            $schedule->category_id = (int) $data['category_id'];
            $schedule->department_id = (int) $data['department_id'];
            $schedule->title = trim((string) $data['title']);
            $schedule->description = trim((string) $data['description']);
            $schedule->frequency = $frequency;
            $schedule->first_run_at = $firstRunUtc;
            $schedule->end_date = $endDate?->format('Y-m-d');
            $schedule->next_run_at = $firstRunUtc;
            $schedule->state = ScheduleState::Enabled;
            $schedule->lock_version = 0;
            $schedule->change_history = [[
                'at' => $now->toIso8601String(),
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'action' => 'created',
                'staff_ids' => $staffIds,
            ]];
            $schedule->save();

            foreach ($staffIds as $staffId) {
                $assign = new TaskScheduleAssignment;
                $assign->schedule_id = $schedule->id;
                $assign->user_id = $staffId;
                $assign->save();
            }

            return $schedule;
        });
    }

    public function updateSchedule(TaskSchedule $schedule, array $data, int $expectedLockVersion, User $actor): TaskSchedule
    {
        $staffIds = array_values(array_unique(array_map('intval', $data['staff_ids'] ?? [])));

        return DB::transaction(function () use ($schedule, $data, $staffIds, $expectedLockVersion, $actor) {
            /** @var TaskSchedule $locked */
            $locked = TaskSchedule::query()->lockForUpdate()->findOrFail($schedule->id);

            if (! $this->policy->update($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to edit this schedule.');
            }

            if ($locked->lock_version !== $expectedLockVersion) {
                throw ValidationException::withMessages(['conflict' => 'Schedule was modified elsewhere. Please refresh.']);
            }

            if (! in_array($locked->state, [ScheduleState::Enabled, ScheduleState::Paused], true)) {
                throw ValidationException::withMessages(['state' => 'Finished or disabled schedules cannot be edited.']);
            }

            $this->validateMastersAndStaff(
                (int) $data['category_id'],
                (int) $data['department_id'],
                $staffIds
            );

            $newFrequency = ScheduleFrequency::from($data['frequency']);
            $newFirstRunUtc = DateHelper::localToUtc($data['first_run_local'])->second(0);
            $newEndDate = ! empty($data['end_date']) ? CarbonImmutable::parse($data['end_date'])->format('Y-m-d') : null;

            if ($newEndDate && $newEndDate < DateHelper::toLocal($newFirstRunUtc)->format('Y-m-d')) {
                throw ValidationException::withMessages(['end_date' => 'End date must be on or after the first occurrence date.']);
            }

            $timingChanged = $locked->frequency !== $newFrequency
                || $locked->first_run_at->toIso8601String() !== $newFirstRunUtc->toIso8601String()
                || ($locked->end_date?->format('Y-m-d') !== $newEndDate);

            $nowMinute = CarbonImmutable::now('UTC')->second(0);

            if ($timingChanged && $locked->state === ScheduleState::Enabled && $locked->next_run_at && $locked->next_run_at->lessThan($nowMinute)) {
                throw ValidationException::withMessages([
                    'timing' => 'This schedule has missed unprocessed occurrences. Process them or pause the schedule before changing timing.',
                ]);
            }

            $locked->category_id = (int) $data['category_id'];
            $locked->department_id = (int) $data['department_id'];
            $locked->title = trim((string) $data['title']);
            $locked->description = trim((string) $data['description']);
            $locked->frequency = $newFrequency;
            $locked->first_run_at = $newFirstRunUtc;
            $locked->end_date = $newEndDate;

            if ($timingChanged && $locked->state === ScheduleState::Enabled) {
                $locked->next_run_at = $this->calculator->firstOccurrenceOnOrAfter(
                    $newFirstRunUtc,
                    $newFrequency,
                    $nowMinute,
                    $newEndDate ? CarbonImmutable::parse($newEndDate) : null
                );
                if ($locked->next_run_at === null) {
                    $locked->state = ScheduleState::Finished;
                }
            }

            TaskScheduleAssignment::query()->where('schedule_id', $locked->id)->delete();
            foreach ($staffIds as $staffId) {
                $assign = new TaskScheduleAssignment;
                $assign->schedule_id = $locked->id;
                $assign->user_id = $staffId;
                $assign->save();
            }

            $history = $locked->change_history ?? [];
            $history[] = [
                'at' => CarbonImmutable::now('UTC')->toIso8601String(),
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'action' => 'updated',
                'timing_changed' => $timingChanged,
                'staff_ids' => $staffIds,
            ];
            $locked->change_history = $history;
            $locked->lock_version++;
            $locked->save();

            return $locked;
        });
    }

    public function pause(TaskSchedule $schedule, User $actor): TaskSchedule
    {
        return DB::transaction(function () use ($schedule, $actor) {
            /** @var TaskSchedule $locked */
            $locked = TaskSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            if (! $this->policy->update($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to pause this schedule.');
            }
            if ($locked->state !== ScheduleState::Enabled) {
                throw ValidationException::withMessages(['state' => 'Only enabled schedules can be paused.']);
            }

            $locked->state = ScheduleState::Paused;
            $locked->next_run_at = null;
            $history = $locked->change_history ?? [];
            $history[] = [
                'at' => CarbonImmutable::now('UTC')->toIso8601String(),
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'action' => 'paused',
            ];
            $locked->change_history = $history;
            $locked->lock_version++;
            $locked->save();

            return $locked;
        });
    }

    public function resume(TaskSchedule $schedule, User $actor): TaskSchedule
    {
        return DB::transaction(function () use ($schedule, $actor) {
            /** @var TaskSchedule $locked */
            $locked = TaskSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            if (! $this->policy->update($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to resume this schedule.');
            }
            if ($locked->state !== ScheduleState::Paused) {
                throw ValidationException::withMessages(['state' => 'Only paused schedules can be resumed.']);
            }

            $staffIds = $locked->assignments()->pluck('user_id')->all();
            $this->validateMastersAndStaff($locked->category_id, $locked->department_id, $staffIds);

            $nowMinute = CarbonImmutable::now('UTC')->second(0);
            $next = $this->calculator->firstOccurrenceOnOrAfter(
                $locked->first_run_at,
                $locked->frequency,
                $nowMinute,
                $locked->end_date
            );

            $locked->state = $next ? ScheduleState::Enabled : ScheduleState::Finished;
            $locked->next_run_at = $next;
            $locked->last_error = null;
            $locked->last_error_at = null;

            $history = $locked->change_history ?? [];
            $history[] = [
                'at' => CarbonImmutable::now('UTC')->toIso8601String(),
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'action' => 'resumed',
                'next_run_at' => $next?->toIso8601String(),
            ];
            $locked->change_history = $history;
            $locked->lock_version++;
            $locked->save();

            return $locked;
        });
    }

    public function disable(TaskSchedule $schedule, User $actor): TaskSchedule
    {
        return DB::transaction(function () use ($schedule, $actor) {
            /** @var TaskSchedule $locked */
            $locked = TaskSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            if (! $this->policy->update($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to disable this schedule.');
            }
            if ($locked->state === ScheduleState::Disabled) {
                return $locked;
            }

            $locked->state = ScheduleState::Disabled;
            $locked->next_run_at = null;
            $history = $locked->change_history ?? [];
            $history[] = [
                'at' => CarbonImmutable::now('UTC')->toIso8601String(),
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'action' => 'disabled',
            ];
            $locked->change_history = $history;
            $locked->lock_version++;
            $locked->save();

            return $locked;
        });
    }

    public function transferOwnership(TaskSchedule $schedule, User $newOwner, string $reason, User $actor): TaskSchedule
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Transfer reason is required.']);
        }
        if (! $newOwner->is_active || ! $newOwner->canAssignTasks()) {
            throw ValidationException::withMessages(['new_owner_id' => 'New owner must be an active assigner or administrator.']);
        }

        return DB::transaction(function () use ($schedule, $newOwner, $reason, $actor) {
            /** @var TaskSchedule $locked */
            $locked = TaskSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            if (! $this->policy->transferOwnership($actor, $locked)) {
                throw new AuthorizationException('You are not authorized to transfer schedule ownership.');
            }

            $oldOwnerId = $locked->owner_id;
            $locked->owner_id = $newOwner->id;
            $history = $locked->change_history ?? [];
            $history[] = [
                'at' => CarbonImmutable::now('UTC')->toIso8601String(),
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'action' => 'ownership_transferred',
                'from_owner_id' => $oldOwnerId,
                'to_owner_id' => $newOwner->id,
                'reason' => $reason,
            ];
            $locked->change_history = $history;
            $locked->lock_version++;
            $locked->save();

            $newOwner->notify(new TaskEventNotification(
                eventType: 'schedule_ownership_transferred',
                message: "Schedule \"{$locked->title}\" ownership was transferred to you.",
                scheduleId: $locked->id,
                actionKey: "sched_owner:{$locked->id}:{$locked->lock_version}"
            ));

            return $locked;
        });
    }

    /**
     * Generate up to $batchLimit due scheduled task occurrences fairly across enabled schedules.
     *
     * @return array{generated: int, errors: int}
     */
    public function generateDueTasks(?int $batchLimit = null): array
    {
        $batchLimit ??= (int) config('tms.schedule_batch_limit', 100);
        $generated = 0;
        $errors = 0;
        $blockedScheduleIds = [];

        while ($generated < $batchLimit) {
            $nowUtc = CarbonImmutable::now('UTC');

            $candidate = TaskSchedule::query()
                ->where('state', ScheduleState::Enabled->value)
                ->whereNotNull('next_run_at')
                ->where('next_run_at', '<=', $nowUtc)
                ->when(count($blockedScheduleIds) > 0, fn ($q) => $q->whereNotIn('id', $blockedScheduleIds))
                ->orderBy('next_run_at')
                ->orderBy('id')
                ->first();

            if (! $candidate) {
                break;
            }

            $result = $this->processSingleDueOccurrence($candidate->id, $nowUtc);
            if ($result === 'generated') {
                $generated++;
            } elseif ($result === 'error') {
                $errors++;
                $blockedScheduleIds[] = $candidate->id;
            } else {
                // Skipped / already processed by concurrent worker
                $blockedScheduleIds[] = $candidate->id;
            }
        }

        return ['generated' => $generated, 'errors' => $errors];
    }

    private function processSingleDueOccurrence(int $scheduleId, CarbonImmutable $nowUtc): string
    {
        return DB::transaction(function () use ($scheduleId, $nowUtc) {
            /** @var TaskSchedule|null $locked */
            $locked = TaskSchedule::query()->lockForUpdate()->find($scheduleId);

            if (! $locked || $locked->state !== ScheduleState::Enabled || ! $locked->next_run_at || $locked->next_run_at->greaterThan($nowUtc)) {
                return 'skip';
            }

            $dueAt = CarbonImmutable::instance($locked->next_run_at)->setTimezone('UTC');

            $validationError = $this->validateScheduleForGeneration($locked);
            if ($validationError !== null) {
                $isNewError = $locked->last_error !== $validationError;
                $locked->last_error = $validationError;
                $locked->last_error_at = $nowUtc;
                $locked->save();

                if ($isNewError) {
                    $this->notifyScheduleFailure($locked, $validationError);
                }

                return 'error';
            }

            // Idempotency check against (schedule_id, scheduled_for)
            $alreadyExists = Task::query()
                ->where('schedule_id', $locked->id)
                ->where('scheduled_for', $dueAt)
                ->exists();

            if (! $alreadyExists) {
                $staffIds = $locked->assignments()->pluck('user_id')->all();
                $staffUsers = User::query()->whereIn('id', $staffIds)->get()->keyBy('id');

                $task = new Task;
                $task->task_no = 'TMP-'.Str::uuid()->toString();
                $task->category_id = $locked->category_id;
                $task->department_id = $locked->department_id;
                $task->request_source = RequestSource::Internal;
                $task->title = $locked->title;
                $task->description = $locked->description;
                $task->status = TaskStatus::Assigned;
                $task->lock_version = 0;
                $task->created_by = $locked->owner_id;
                $task->assigned_by = $locked->owner_id;
                $task->schedule_id = $locked->id;
                $task->scheduled_for = $dueAt;
                $task->save();

                $task->task_no = $this->taskService->buildTaskNumber($task->id, $nowUtc);
                $task->save();

                $this->taskService->recordActivity($task->id, null, 'schedule_generated', null, TaskStatus::Assigned->value, [
                    'schedule_id' => $locked->id,
                    'scheduled_for' => $dueAt->toIso8601String(),
                    'owner_id' => $locked->owner_id,
                ], $nowUtc);

                foreach ($staffIds as $staffId) {
                    $this->taskService->createAssignmentRow($task->id, $staffId, $locked->owner_id, $nowUtc);
                    $staffUser = $staffUsers->get($staffId);
                    if ($staffUser) {
                        $this->taskService->recordActivity($task->id, null, 'assignment_added', null, null, [
                            'user_id' => $staffUser->id,
                            'user_name' => $staffUser->name,
                        ], $nowUtc);

                        $staffUser->notify(new TaskEventNotification(
                            eventType: 'schedule_task_generated',
                            message: "Scheduled task {$task->task_no} has been assigned to you.",
                            taskId: $task->id,
                            taskNo: $task->task_no,
                            actionKey: "sched_gen:{$locked->id}:{$dueAt->timestamp}:{$staffUser->id}"
                        ));
                    }
                }
            }

            // Advance schedule in same transaction
            $next = $this->calculator->nextOccurrence(
                $locked->first_run_at,
                $dueAt,
                $locked->frequency,
                $locked->end_date
            );

            $locked->last_run_at = $dueAt;
            $locked->last_error = null;
            $locked->last_error_at = null;
            $locked->next_run_at = $next;
            if ($next === null) {
                $locked->state = ScheduleState::Finished;
            }
            $locked->save();

            return 'generated';
        });
    }

    private function validateScheduleForGeneration(TaskSchedule $schedule): ?string
    {
        $owner = User::find($schedule->owner_id);
        if (! $owner || ! $owner->is_active || ! $owner->canAssignTasks()) {
            return 'Schedule owner is inactive or no longer eligible to own tasks.';
        }

        if (! TaskCategory::query()->where('id', $schedule->category_id)->where('is_active', true)->exists()) {
            return 'Schedule category is inactive.';
        }

        if (! Department::query()->where('id', $schedule->department_id)->where('is_active', true)->exists()) {
            return 'Schedule department is inactive.';
        }

        $staffIds = $schedule->assignments()->pluck('user_id')->all();
        if (count($staffIds) === 0) {
            return 'Schedule has no assigned staff.';
        }

        $validStaffCount = User::query()
            ->whereIn('id', $staffIds)
            ->where('is_active', true)
            ->count();

        if ($validStaffCount !== count($staffIds)) {
            return 'One or more assigned staff members on this schedule are inactive or ineligible.';
        }

        return null;
    }

    private function notifyScheduleFailure(TaskSchedule $schedule, string $error): void
    {
        $owner = User::find($schedule->owner_id);
        $notifiedIds = [];

        if ($owner && $owner->is_active) {
            $owner->notify(new TaskEventNotification(
                eventType: 'schedule_error',
                message: "Scheduled task \"{$schedule->title}\" failed to generate: {$error}",
                scheduleId: $schedule->id,
                actionKey: 'sched_err:'.$schedule->id.':'.md5($error)
            ));
            $notifiedIds[] = $owner->id;
        }

        $admins = User::query()->active()->role(Role::Admin)->whereNotIn('id', $notifiedIds)->get();
        foreach ($admins as $admin) {
            $admin->notify(new TaskEventNotification(
                eventType: 'schedule_error',
                message: "Scheduled task \"{$schedule->title}\" failed to generate: {$error}",
                scheduleId: $schedule->id,
                actionKey: 'sched_err:'.$schedule->id.':'.md5($error).':'.$admin->id
            ));
        }
    }

    private function validateMastersAndStaff(int $categoryId, int $departmentId, array $staffIds): void
    {
        if (! TaskCategory::query()->where('id', $categoryId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['category_id' => 'Selected category is invalid or inactive.']);
        }
        if (! Department::query()->where('id', $departmentId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['department_id' => 'Selected department is invalid or inactive.']);
        }
        if (count($staffIds) === 0) {
            throw ValidationException::withMessages(['staff_ids' => 'At least one active user is required.']);
        }

        $validCount = User::query()
            ->whereIn('id', $staffIds)
            ->where('is_active', true)
            ->count();

        if ($validCount !== count($staffIds)) {
            throw ValidationException::withMessages(['staff_ids' => 'One or more selected staff members are inactive or not eligible.']);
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
