<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\ScheduleState;
use App\Enums\TaskStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class UserService
{
    public function createUser(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = new User;
            $user->name = trim($data['name']);
            $user->email = mb_strtolower(trim($data['email']));
            $user->password = Hash::make($data['temporary_password']);
            $user->role = $data['role'] instanceof Role ? $data['role'] : Role::from($data['role']);
            $user->is_active = true;
            $user->must_change_password = true;
            $user->theme = $data['theme'] ?? 'system';
            $user->save();

            return $user;
        });
    }

    public function updateUser(User $target, array $data): User
    {
        return DB::transaction(function () use ($target, $data) {
            /** @var User $locked */
            $locked = User::query()->lockForUpdate()->findOrFail($target->id);

            $newRole = $data['role'] instanceof Role ? $data['role'] : Role::from($data['role']);

            if ($locked->role !== $newRole) {
                $this->assertSafeToLeaveRoleOrDeactivate($locked, changingRoleTo: $newRole);
                $locked->role = $newRole;
            }

            $locked->name = trim($data['name']);
            $locked->email = mb_strtolower(trim($data['email']));
            $locked->save();

            return $locked;
        });
    }

    public function resetPassword(User $target, string $temporaryPassword): User
    {
        return DB::transaction(function () use ($target, $temporaryPassword) {
            /** @var User $locked */
            $locked = User::query()->lockForUpdate()->findOrFail($target->id);
            $locked->password = Hash::make($temporaryPassword);
            $locked->must_change_password = true;
            $locked->save();

            $this->revokeSessions($locked);

            return $locked;
        });
    }

    public function setActive(User $target, bool $active): User
    {
        return DB::transaction(function () use ($target, $active) {
            /** @var User $locked */
            $locked = User::query()->lockForUpdate()->findOrFail($target->id);

            if (! $active && $locked->is_active) {
                $this->assertSafeToLeaveRoleOrDeactivate($locked);
                $locked->is_active = false;
                $locked->save();
                $this->revokeSessions($locked);
            } elseif ($active && ! $locked->is_active) {
                $locked->is_active = true;
                $locked->save();
            }

            return $locked;
        });
    }

    private function assertSafeToLeaveRoleOrDeactivate(User $user, ?Role $changingRoleTo = null): void
    {
        $isLeavingAdmin = $user->isAdmin() && ($changingRoleTo === null || $changingRoleTo !== Role::Admin);

        if ($isLeavingAdmin && $user->is_active) {
            $otherActiveAdmins = User::query()
                ->where('role', Role::Admin->value)
                ->where('is_active', true)
                ->where('id', '!=', $user->id)
                ->count();

            if ($otherActiveAdmins === 0) {
                throw ValidationException::withMessages([
                    'user' => 'Cannot deactivate or demote the last active administrator.',
                ]);
            }
        }

        // Check task obligations if tasks table exists
        if (Schema::hasTable('tasks')) {
            $isLosingOwnershipRole = $changingRoleTo === null || ! in_array($changingRoleTo, [Role::Admin, Role::Assigner], true);

            if ($isLosingOwnershipRole) {
                $ownedNonterminal = DB::table('tasks')
                    ->where('assigned_by', $user->id)
                    ->whereNotIn('status', [TaskStatus::Completed->value, TaskStatus::Cancelled->value])
                    ->count();

                if ($ownedNonterminal > 0) {
                    throw ValidationException::withMessages([
                        'user' => "User owns {$ownedNonterminal} active task(s). Transfer task ownership before changing role or deactivating.",
                    ]);
                }
            }

            if ($changingRoleTo === null) {
                $soleStaffTasks = DB::table('task_assignments as ta')
                    ->join('tasks as t', 't.id', '=', 'ta.task_id')
                    ->where('ta.user_id', $user->id)
                    ->where('ta.active_marker', 1)
                    ->whereIn('t.status', [
                        TaskStatus::Open->value,
                        TaskStatus::Assigned->value,
                        TaskStatus::InProgress->value,
                    ])
                    ->whereNotExists(function ($query) use ($user) {
                        $query->select(DB::raw(1))
                            ->from('task_assignments as other')
                            ->join('users as u', 'u.id', '=', 'other.user_id')
                            ->whereColumn('other.task_id', 'ta.task_id')
                            ->where('other.active_marker', 1)
                            ->where('other.user_id', '!=', $user->id)
                            ->where('u.is_active', true);
                    })
                    ->count();

                if ($soleStaffTasks > 0) {
                    throw ValidationException::withMessages([
                        'user' => "User is the sole active assignee on {$soleStaffTasks} active task(s). Assign a replacement first.",
                    ]);
                }
            }
        }

        // Check schedule obligations if task_schedules table exists
        if (Schema::hasTable('task_schedules')) {
            $isLosingOwnershipRole = $changingRoleTo === null || ! in_array($changingRoleTo, [Role::Admin, Role::Assigner], true);

            if ($isLosingOwnershipRole) {
                $ownedEnabledSchedules = DB::table('task_schedules')
                    ->where('owner_id', $user->id)
                    ->where('state', ScheduleState::Enabled->value)
                    ->count();

                if ($ownedEnabledSchedules > 0) {
                    throw ValidationException::withMessages([
                        'user' => "User owns {$ownedEnabledSchedules} enabled schedule(s). Transfer schedule ownership first.",
                    ]);
                }
            }

            if ($changingRoleTo === null) {
                $soleScheduleStaff = DB::table('task_schedule_assignments as tsa')
                    ->join('task_schedules as ts', 'ts.id', '=', 'tsa.schedule_id')
                    ->where('tsa.user_id', $user->id)
                    ->where('ts.state', ScheduleState::Enabled->value)
                    ->whereNotExists(function ($query) use ($user) {
                        $query->select(DB::raw(1))
                            ->from('task_schedule_assignments as other')
                            ->join('users as u', 'u.id', '=', 'other.user_id')
                            ->whereColumn('other.schedule_id', 'tsa.schedule_id')
                            ->where('other.user_id', '!=', $user->id)
                            ->where('u.is_active', true);
                    })
                    ->count();

                if ($soleScheduleStaff > 0) {
                    throw ValidationException::withMessages([
                        'user' => "User is the sole active staff member on {$soleScheduleStaff} enabled schedule(s). Add a replacement first.",
                    ]);
                }
            }
        }
    }

    private function revokeSessions(User $user): void
    {
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }
}
