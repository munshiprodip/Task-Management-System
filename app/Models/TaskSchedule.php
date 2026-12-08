<?php

namespace App\Models;

use App\Enums\ScheduleFrequency;
use App\Enums\ScheduleState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskSchedule extends Model
{
    use HasFactory;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'frequency' => ScheduleFrequency::class,
            'state' => ScheduleState::class,
            'first_run_at' => 'datetime',
            'end_date' => 'date',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
            'last_error_at' => 'datetime',
            'change_history' => 'array',
            'lock_version' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TaskCategory::class, 'category_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TaskScheduleAssignment::class, 'schedule_id');
    }

    public function generatedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'schedule_id')->orderByDesc('scheduled_for');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->isAssigner()) {
            return $query->where('owner_id', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }
}
