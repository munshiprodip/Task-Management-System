<?php

namespace Database\Seeders;

use App\Models\TaskCategory;
use Illuminate\Database\Seeder;

class TaskCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'User Support',
            'Maintenance Request',
            'New Site Work',
            'Scheduled Task',
        ];

        foreach ($categories as $name) {
            TaskCategory::firstOrCreate(
                ['name' => $name],
                ['is_active' => true]
            );
        }
    }
}
