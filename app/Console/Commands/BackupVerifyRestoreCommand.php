<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Backup;
use App\Notifications\BackupFailed;
use App\Services\Backup\RestoreService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Rehearses a real restore into a throwaway database and directory.
 *
 * An archive that has never been restored is not a backup — it is an
 * untested assumption. Until this command succeeds against an archive, the
 * UI reports it as unverified.
 *
 * Nothing here touches live data: a scratch database is created, checked and
 * dropped again.
 */
class BackupVerifyRestoreCommand extends Command
{
    protected $signature = 'backup:verify-restore
                            {archive? : Archive filename. Defaults to the newest unverified completed backup.}
                            {--keep : Leave the scratch database and files in place for inspection}';

    protected $description = 'Restore a backup into an isolated scratch environment and verify it';

    public function handle(RestoreService $restore): int
    {
        if (! config('archhub.backup.verify.enabled')) {
            $this->warn('Restore verification is disabled (archhub.backup.verify.enabled).');

            return self::SUCCESS;
        }

        $backup = $this->resolveBackup();

        if (! $backup) {
            $this->info('No completed backup available to verify.');

            return self::SUCCESS;
        }

        $disk = Storage::disk($backup->disk);

        if (! $disk->exists($backup->filename)) {
            $this->failVerification($backup, 'Archive file is missing from the backups disk.');

            return self::FAILURE;
        }

        $this->line("Verifying <info>{$backup->filename}</info> by restoring it for real…");

        $backup->update(['verification_status' => 'running']);

        $suffix = 'verify_'.CarbonImmutable::now('UTC')->format('Ymd_His');
        $database = null;
        $diagramsPath = null;

        try {
            $inspection = $restore->inspect($disk->path($backup->filename));

            if (! $inspection['validation']['ok']) {
                $reason = collect($inspection['validation']['checks'])
                    ->reject(fn (array $c) => $c['ok'])
                    ->map(fn (array $c) => $c['label'])
                    ->implode(', ');

                $this->failVerification($backup, "Archive failed authentication: {$reason}");

                return self::FAILURE;
            }

            $result = $restore->restoreToNewTargets($disk->path($backup->filename), $suffix);
            $database = $result['database'];
            $diagramsPath = $result['diagrams_path'];

            $validation = $restore->validateRestored($database, $diagramsPath, $inspection['manifest']);

            foreach ($validation['checks'] as $check) {
                $mark = $check['ok'] ? '<info>  ✓</info>' : '<fg=red>  ✗</>';
                $this->line("{$mark} {$check['label']} — {$check['detail']}");
            }

            if (! $validation['ok']) {
                $failed = collect($validation['checks'])
                    ->reject(fn (array $c) => $c['ok'])
                    ->map(fn (array $c) => $c['label'].': '.$c['detail'])
                    ->implode('; ');

                $this->failVerification($backup, $failed);

                return self::FAILURE;
            }

            $summary = collect($validation['checks'])->map(fn (array $c) => $c['label'].' — '.$c['detail'])->implode("\n");

            $backup->update([
                'verification_status' => 'verified',
                'verified_at' => now(),
                'verification_notes' => $summary,
            ]);

            ActivityLog::record(
                'backup.verified',
                "verified **{$backup->filename}** by restoring it into a scratch database",
                $backup,
            );

            $this->newLine();
            $this->info("Verified. {$backup->filename} restores cleanly.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->failVerification($backup, $e->getMessage());

            return self::FAILURE;
        } finally {
            if ($this->option('keep')) {
                $this->warn("Scratch environment kept: database {$database}, files {$diagramsPath}");
            } else {
                $this->cleanUp($restore, $database, $diagramsPath);
            }
        }
    }

    private function resolveBackup(): ?Backup
    {
        if ($name = $this->argument('archive')) {
            return Backup::where('filename', $name)->first()
                ?? tap(null, fn () => $this->error("No backup record for {$name}"));
        }

        return Backup::where('status', Backup::STATUS_COMPLETED)
            ->whereNotNull('filename')
            ->orderByRaw("CASE WHEN verification_status = 'verified' THEN 1 ELSE 0 END")
            ->orderByDesc('created_at')
            ->first();
    }

    private function cleanUp(RestoreService $restore, ?string $database, ?string $diagramsPath): void
    {
        try {
            if ($database) {
                $restore->dropDatabase($database);
                $this->line("  cleaned up scratch database {$database}");
            }
        } catch (Throwable $e) {
            $this->warn("  Could not drop scratch database {$database}: ".$e->getMessage());
        }

        try {
            if ($diagramsPath && is_dir($diagramsPath)) {
                File::deleteDirectory($diagramsPath);
                $this->line('  cleaned up scratch diagram files');
            }
        } catch (Throwable $e) {
            $this->warn('  Could not remove scratch files: '.$e->getMessage());
        }
    }

    private function failVerification(Backup $backup, string $reason): void
    {
        $backup->update([
            'verification_status' => 'failed',
            'verified_at' => now(),
            'verification_notes' => mb_substr($reason, 0, 2000),
        ]);

        $this->error('Verification FAILED: '.$reason);

        BackupFailed::notifyAdministrators(
            'Backup verification failed',
            "Archive {$backup->filename} could not be restored into a scratch environment.",
            $reason,
        );
    }
}
