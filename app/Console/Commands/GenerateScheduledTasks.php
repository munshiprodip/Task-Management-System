<?php

namespace App\Console\Commands;

use App\Services\ScheduleService;
use Illuminate\Console\Command;

class GenerateScheduledTasks extends Command
{
    protected $signature = 'tms:generate-scheduled-tasks {--limit=100 : Maximum occurrences to process per run}';

    protected $description = 'Generate due tasks from enabled task schedules';

    public function handle(ScheduleService $scheduleService): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $result = $scheduleService->generateDueTasks($limit);

        $this->info("Generated {$result['generated']} scheduled task(s); {$result['errors']} schedule error(s).");

        return self::SUCCESS;
    }
}
