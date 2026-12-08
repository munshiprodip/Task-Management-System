<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('assigned_at');
            $table->foreignId('removed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('removed_at')->nullable();
            $table->smallInteger('active_marker')->nullable();
            $table->timestamps();

            $table->unique(['task_id', 'user_id', 'active_marker'], 'task_assignments_active_unique');
            $table->index(['user_id', 'active_marker', 'task_id']);
            $table->index(['task_id', 'active_marker']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_assignments');
    }
};
