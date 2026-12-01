<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Diagram;
use App\Services\Backup\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Empties the diagram recycle bin.
 *
 * The UI promises deleted diagrams are recoverable for a fixed window and
 * purged afterwards; without this command the rows stay soft-deleted and the
 * files accumulate on disk forever.
 *
 * It takes the backup lock, because removing files while a backup is taring
 * them would produce an archive whose database rows point at files that are
 * no longer present.
 */
class DiagramsPruneCommand extends Command
{
    protected $signature = 'diagrams:prune
                            {--dry-run : Report what would be purged without deleting}
                            {--days= : Override the configured retention window}';

    protected $description = 'Permanently remove diagrams deleted longer ago than the retention window';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('ayilarc.uploads.recycle_bin_days'));
        $cutoff = now()->subDays($days);
        $dryRun = (bool) $this->option('dry-run');

        $expired = Diagram::onlyTrashed()->where('deleted_at', '<', $cutoff)->get();

        if ($expired->isEmpty()) {
            $this->info("Nothing to purge. No diagrams deleted before {$cutoff->format('d M Y H:i')}.");

            return self::SUCCESS;
        }

        if ($dryRun) {
            foreach ($expired as $diagram) {
                $this->line("  would purge  {$diagram->title}  (deleted {$diagram->deleted_at->diffForHumans()})");
            }
            $this->info("Dry run: {$expired->count()} diagram(s) would be purged.");

            return self::SUCCESS;
        }

        $lock = Cache::lock(BackupService::LOCK_KEY, 600);

        if (! $lock->get()) {
            $this->warn('A backup is running; skipping this purge so the archive stays consistent.');

            return self::SUCCESS;
        }

        $purged = 0;
        $missing = 0;

        try {
            $disk = Storage::disk(config('ayilarc.uploads.disk'));

            foreach ($expired as $diagram) {
                if ($disk->exists($diagram->file_path)) {
                    $disk->delete($diagram->file_path);
                } else {
                    // Already gone: still drop the row so the bin drains.
                    $missing++;
                }

                $diagram->forceDelete();
                $purged++;
            }
        } finally {
            $lock->release();
        }

        ActivityLog::record(
            'diagram.purged',
            sprintf('purged %d diagram(s) from the recycle bin older than %d days', $purged, $days),
        );

        $this->info("Purged {$purged} diagram(s).".($missing ? " {$missing} file(s) were already missing from disk." : ''));

        return self::SUCCESS;
    }
}
