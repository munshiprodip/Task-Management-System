<?php

namespace App\Models;

use App\Enums\RequestSource;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    use HasFactory;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'request_source' => RequestSource::class,
            'status' => TaskStatus::class,
            'lock_version' => 'integer',
            'scheduled_for' => 'datetime',
            'resolved_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TaskCategory::class, 'category_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TaskSchedule::class, 'schedule_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class);
    }

    public function activeAssignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class)->where('active_marker', 1);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('created_at')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class)->orderBy('created_at')->orderBy('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(TaskActivity::class)->orderBy('created_at')->orderBy('id');
    }

    public function reassignmentRequests(): HasMany
    {
        return $this->hasMany(ReassignmentRequest::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function pendingReassignments(): HasMany
    {
        return $this->hasMany(ReassignmentRequest::class)->where('pending_marker', 1);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->canAssignTasks()) {
            return $query;
        }

        if ($user->isReceptionist()) {
            return $query->where(fn (Builder $q) => $q
                ->where('created_by', $user->id)
                ->orWhereHas('activeAssignments', fn (Builder $a) => $a->where('user_id', $user->id)));
        }

        return $query->whereHas('activeAssignments', fn (Builder $q) => $q->where('user_id', $user->id));
    }

    public function hasActiveAssignee(int $userId): bool
    {
        return $this->activeAssignments()->where('user_id', $userId)->exists();
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->assigned_by === $user->id;
    }
}
