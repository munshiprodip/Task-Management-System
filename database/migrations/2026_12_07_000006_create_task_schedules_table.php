<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('task_categories')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->string('location_detail', 255)->nullable();
            $table->string('title', 200);
            $table->text('description');
            $table->string('frequency', 10);
            $table->dateTime('first_run_at');
            $table->date('end_date')->nullable();
            $table->dateTime('next_run_at')->nullable();
            $table->dateTime('last_run_at')->nullable();
            $table->string('state', 15);
            $table->text('last_error')->nullable();
            $table->dateTime('last_error_at')->nullable();
            $table->json('change_history')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            $table->index(['state', 'next_run_at']);
            $table->index(['owner_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_schedules');
    }
};
