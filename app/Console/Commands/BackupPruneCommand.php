<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Backup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Retention policy — deliberately conservative. Deleting a backup that was
 * still needed is unrecoverable, so every rule here only ever *protects*
 * more archives than the plain count would.
 *
 *   • keep the N most recent completed `daily` archives   (default 7)
 *   • keep the N most recent completed `weekly` archives  (default 4)
 *   • always keep the most recent completed archive, whatever its tier
 *   • always keep the most recent *verified* archive
 *   • failed rows are tidied after 7 days, with any partial file
 */
class BackupPruneCommand extends Command
{
    protected $signature = 'backup:prune {--dry-run : List what would be deleted and exit}';

    protected $description = 'Apply the backup retention policy';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $keep = collect();

        foreach (['daily' => 'daily', 'weekly' => 'weekly'] as $tier) {
            $limit = (int) config("ayilarc.backup.retention.{$tier}");

            $keep = $keep->merge(
                Backup::where('tier', $tier)
                    ->where('status', Backup::STATUS_COMPLETED)
                    ->orderByDesc('created_at')
                    ->limit($limit)
                    ->pluck('id')
            );
        }

        // Safety nets, independent of tier counts.
        $latest = Backup::where('status', Backup::STATUS_COMPLETED)->latest('created_at')->value('id');
        if ($latest) {
            $keep->push($latest);
        }

        if (config('ayilarc.backup.retention.keep_last_verified')) {
            $lastVerified = Backup::where('status', Backup::STATUS_COMPLETED)
                ->where('verification_status', 'verified')
                ->latest('verified_at')
                ->value('id');

            if ($lastVerified) {
                $keep->push($lastVerified);
            }
        }

        $keep = $keep->unique();

        $expired = Backup::where('status', Backup::STATUS_COMPLETED)
            ->whereNotIn('id', $keep)
            ->orderBy('created_at')
            ->get();

        $staleFailures = Backup::where('status', Backup::STATUS_FAILED)
            ->where('created_at', '<', now()->subDays(7))
            ->get();

        if ($expired->isEmpty() && $staleFailures->isEmpty()) {
            $this->info('Nothing to prune. '.$keep->count().' archive(s) retained by policy.');

            return self::SUCCESS;
        }

        foreach ($expired->concat($staleFailures) as $backup) {
            $label = $backup->filename ?: "#{$backup->id} ({$backup->status})";

            if ($dryRun) {
                $this->line("  would delete  {$label}  ".$backup->created_at->format('d M Y'));

                continue;
            }

            $this->deleteArchive($backup);
            $this->line("  deleted  {$label}");
        }

        if (! $dryRun) {
            ActivityLog::record(
                'backup.pruned',
                sprintf('pruned %d expired backup archive(s)', $expired->count() + $staleFailures->count()),
            );
        }

        $this->info(($dryRun ? 'Dry run. ' : '').$keep->count().' archive(s) retained by policy.');

        return self::SUCCESS;
    }

    private function deleteArchive(Backup $backup): void
    {
        if ($backup->filename) {
            Storage::disk($backup->disk)->delete($backup->filename);

            if ($offsite = config('ayilarc.backup.offsite_disk')) {
                Storage::disk($offsite)->delete($backup->filename);
            }
        }

        $backup->delete();
    }
}
