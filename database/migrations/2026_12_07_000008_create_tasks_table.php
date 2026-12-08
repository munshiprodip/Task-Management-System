<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('task_no', 40)->unique();
            $table->string('creation_token', 36)->nullable()->unique();
            $table->string('creation_payload_hash', 64)->nullable();
            $table->foreignId('category_id')->constrained('task_categories')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->string('location_detail', 255)->nullable();
            $table->string('requester_name', 150)->nullable();
            $table->string('requester_contact', 50)->nullable();
            $table->string('request_source', 20);
            $table->string('title', 200);
            $table->text('description');
            $table->string('status', 20);
            $table->unsignedInteger('lock_version')->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained('task_schedules')->restrictOnDelete();
            $table->dateTime('scheduled_for')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['schedule_id', 'scheduled_for']);
            $table->index(['status', 'created_at']);
            $table->index(['assigned_by', 'status']);
            $table->index(['department_id', 'created_at']);
            $table->index(['category_id', 'created_at']);
            $table->index('completed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
