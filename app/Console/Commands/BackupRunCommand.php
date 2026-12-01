<?php

namespace App\Console\Commands;

use App\Jobs\CreateBackupJob;
use App\Models\Backup;
use Illuminate\Console\Command;

class BackupRunCommand extends Command
{
    protected $signature = 'backup:run
                            {--sync : Run in this process instead of dispatching to the queue}
                            {--tier= : Force daily or weekly instead of deciding automatically}
                            {--allow-inconsistent : Archive even if some referenced diagram files are missing}';

    protected $description = 'Create a full backup (database dump + diagram files + manifest)';

    public function handle(): int
    {
        if (Backup::hasActiveRun()) {
            $this->warn('A backup is already pending or running. Nothing dispatched.');

            return self::SUCCESS;
        }

        $backup = Backup::create([
            'status' => Backup::STATUS_PENDING,
            'trigger' => 'scheduled',
            'tier' => $this->option('tier') ?: $this->decideTier(),
        ]);

        $this->info("Backup #{$backup->id} queued (tier: {$backup->tier}).");

        if ($this->option('sync')) {
            dispatch_sync(new CreateBackupJob($backup->id, (bool) $this->option('allow-inconsistent')));
        } else {
            CreateBackupJob::dispatch($backup->id, (bool) $this->option('allow-inconsistent'));
        }

        $backup->refresh();

        if ($backup->status === Backup::STATUS_FAILED) {
            $this->error('Backup failed: '.$backup->error);

            return self::FAILURE;
        }

        if ($backup->isCompleted()) {
            $this->info("Created {$backup->filename} ({$backup->humanSize()}) in {$backup->duration()}.");
        }

        return self::SUCCESS;
    }

    /**
     * The first successful backup of an ISO week is the weekly one; the rest
     * of the week is daily. That gives the retention policy two independent
     * ladders to prune.
     */
    private function decideTier(): string
    {
        $weeklyThisWeek = Backup::where('tier', 'weekly')
            ->where('status', Backup::STATUS_COMPLETED)
            ->where('created_at', '>=', now()->startOfWeek())
            ->exists();

        return $weeklyThisWeek ? 'daily' : 'weekly';
    }
}
