<?php

namespace App\Console\Commands;

use App\Models\TaskAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupOrphanAttachments extends Command
{
    protected $signature = 'tms:cleanup-orphan-attachments {--dry-run : List orphan files without deleting them}';

    protected $description = 'Remove private task attachment files that are no longer referenced in the database';

    public function handle(): int
    {
        $disk = Storage::disk('private');
        $files = $disk->allFiles('tasks');

        if (count($files) === 0) {
            $this->info('No task files found.');

            return self::SUCCESS;
        }

        $referenced = TaskAttachment::query()
            ->where('disk', 'private')
            ->pluck('path')
            ->flip()
            ->all();

        $orphans = array_values(array_filter($files, fn (string $path) => ! isset($referenced[$path])));

        if (count($orphans) === 0) {
            $this->info('No orphan attachment files found.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');

        foreach ($orphans as $path) {
            if ($dryRun) {
                $this->line("[DRY-RUN] Orphan: {$path}");
            } else {
                $disk->delete($path);
                $this->line("Deleted orphan: {$path}");
            }
        }

        $this->info($dryRun
            ? count($orphans).' orphan file(s) found (dry-run).'
            : count($orphans).' orphan file(s) deleted.');

        return self::SUCCESS;
    }
}
