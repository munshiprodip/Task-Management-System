<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskScheduleAssignment extends Model
{
    protected $guarded = ['*'];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TaskSchedule::class, 'schedule_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
