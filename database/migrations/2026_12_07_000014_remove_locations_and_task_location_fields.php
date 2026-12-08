<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tasks')) {
            Schema::table('tasks', function (Blueprint $table) {
                if (Schema::hasColumn('tasks', 'location_id')) {
                    $table->dropConstrainedForeignId('location_id');
                }
                if (Schema::hasColumn('tasks', 'location_detail')) {
                    $table->dropColumn('location_detail');
                }
            });
        }

        if (Schema::hasTable('task_schedules')) {
            Schema::table('task_schedules', function (Blueprint $table) {
                if (Schema::hasColumn('task_schedules', 'location_id')) {
                    $table->dropConstrainedForeignId('location_id');
                }
                if (Schema::hasColumn('task_schedules', 'location_detail')) {
                    $table->dropColumn('location_detail');
                }
            });
        }

        Schema::dropIfExists('locations');
    }

    public function down(): void
    {
        if (! Schema::hasTable('locations')) {
            Schema::create('locations', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150)->unique();
                $table->string('description', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('tasks') && ! Schema::hasColumn('tasks', 'location_id')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->after('department_id')->constrained('locations')->restrictOnDelete();
                $table->string('location_detail', 255)->nullable()->after('location_id');
            });
        }

        if (Schema::hasTable('task_schedules') && ! Schema::hasColumn('task_schedules', 'location_id')) {
            Schema::table('task_schedules', function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->after('department_id')->constrained('locations')->restrictOnDelete();
                $table->string('location_detail', 255)->nullable()->after('location_id');
            });
        }
    }
};
