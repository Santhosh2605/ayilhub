<?php

namespace App\Jobs;

use App\Models\ActivityLog;
use App\Models\Backup;
use App\Notifications\BackupFailed;
use App\Services\Backup\BackupService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CreateBackupJob implements ShouldQueue
{
    use Queueable;

    /** One attempt: a half-finished dump should not be silently retried. */
    public int $tries = 1;

    public int $timeout;

    public function __construct(
        public readonly int $backupId,
        /** Capture a damaged state anyway — used by the pre-restore safety backup. */
        public readonly bool $allowInconsistent = false,
    ) {
        $this->timeout = (int) config('archhub.backup.timeout') + 120;
    }

    public function handle(BackupService $service): void
    {
        $backup = Backup::find($this->backupId);

        if (! $backup || ! $backup->isInProgress()) {
            return;
        }

        // Exclusive for the whole run: blocks a second backup, and blocks
        // anything that would delete diagram files mid-archive.
        $lock = Cache::lock(BackupService::LOCK_KEY, $this->timeout);

        if (! $lock->get()) {
            $backup->update([
                'status' => Backup::STATUS_FAILED,
                'error' => 'Another backup or retention task is already running. Try again when it finishes.',
                'finished_at' => now(),
            ]);

            return;
        }

        $backup->update(['status' => Backup::STATUS_RUNNING, 'started_at' => now()]);

        try {
            $result = $service->create($backup, $this->allowInconsistent);

            $backup->update([
                'status' => Backup::STATUS_COMPLETED,
                'filename' => $result['filename'],
                'disk' => config('archhub.backup.disk'),
                'size' => $result['size'],
                'checksum' => $result['checksum'],
                'manifest' => $result['manifest'],
                'finished_at' => now(),
                'error' => null,
            ]);

            $this->copyOffsite($backup);

            ActivityLog::record(
                'backup.created',
                "created backup **{$result['filename']}** ({$backup->humanSize()})",
                $backup,
            );
        } catch (Throwable $e) {
            $this->fail($e);

            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * Copy the finished archive to a second disk when one is configured.
     * A failure here is reported but does not invalidate the local backup.
     */
    private function copyOffsite(Backup $backup): void
    {
        $offsite = config('archhub.backup.offsite_disk');

        if (! $offsite) {
            return;
        }

        try {
            $source = Storage::disk($backup->disk)->readStream($backup->filename);
            Storage::disk($offsite)->writeStream($backup->filename, $source);

            if (is_resource($source)) {
                fclose($source);
            }

            $backup->update([
                'verification_notes' => trim(($backup->verification_notes ?? '')."\nCopied off-site to [{$offsite}]."),
            ]);
        } catch (Throwable $e) {
            Log::error('Off-site backup copy failed', ['backup' => $backup->id, 'error' => $e->getMessage()]);

            $backup->update([
                'error' => 'Archive created locally, but the off-site copy failed: '.$e->getMessage(),
            ]);

            BackupFailed::notifyAdministrators(
                'Off-site backup copy failed',
                "Backup {$backup->filename} was created locally but could not be copied to the [{$offsite}] disk.",
                $e->getMessage(),
            );
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->fail($e);
    }

    private function fail(?Throwable $e): void
    {
        $backup = Backup::find($this->backupId);

        if (! $backup || $backup->status === Backup::STATUS_COMPLETED) {
            return;
        }

        $message = $e?->getMessage() ?? 'Unknown error';

        $backup->update([
            'status' => Backup::STATUS_FAILED,
            'error' => mb_substr($message, 0, 2000),
            'finished_at' => now(),
        ]);

        Log::error('Backup failed', ['backup' => $backup->id, 'error' => $message]);

        BackupFailed::notifyAdministrators(
            'Backup failed',
            "Backup #{$backup->id} did not complete.",
            $message,
        );
    }
}
