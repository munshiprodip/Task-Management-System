<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed only safe baseline master categories.
     * Never create default accounts or demo data here.
     */
    public function run(): void
    {
        $this->call([
            TaskCategorySeeder::class,
        ]);
    }
}
