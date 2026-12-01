<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\CreateBackupJob;
use App\Models\ActivityLog;
use App\Models\Backup;
use App\Services\Backup\RestoreService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class BackupController extends Controller
{
    public function index(): View
    {
        return view('admin.backups.index', [
            'tab' => 'backup-management',
            'section' => 'backups',
            'backups' => Backup::with('requester')->latest()->paginate(15),
            'running' => Backup::hasActiveRun(),
            'retention' => config('archhub.backup.retention'),
            'diskUsage' => $this->diskUsage(),
        ]);
    }

    public function store(): RedirectResponse
    {
        if (Backup::hasActiveRun()) {
            return back()->with('status', 'A backup is already in progress.');
        }

        $backup = Backup::create([
            'requested_by' => Auth::id(),
            'status' => Backup::STATUS_PENDING,
            'trigger' => 'manual',
            'tier' => 'daily',
        ]);

        // Queued, never inline: pg_dump can outlive an HTTP request.
        CreateBackupJob::dispatch($backup->id);

        ActivityLog::record('backup.requested', 'requested a manual backup', $backup);

        return back()->with('status', 'Backup queued. This page refreshes as it progresses.');
    }

    public function download(Backup $backup): StreamedResponse
    {
        abort_unless($backup->isCompleted() && $backup->exists(), 404);

        ActivityLog::record(
            'backup.downloaded',
            "downloaded backup **{$backup->filename}**",
            $backup,
        );

        return Storage::disk($backup->disk)->download($backup->filename);
    }

    /**
     * Authenticate an archive and show the operator exactly what it contains
     * and which command to run. This screen never restores anything — see
     * OPERATIONS.md for why restore is a CLI-only operation.
     */
    public function validateArchive(Backup $backup, RestoreService $restore): View
    {
        abort_unless($backup->isCompleted(), 404);

        $path = $backup->absolutePath();
        $error = null;
        $inspection = null;

        if (! $path) {
            $error = 'The archive file is no longer present on the backups disk.';
        } else {
            try {
                $inspection = $restore->inspect($path);
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        ActivityLog::record(
            'backup.validated',
            "ran a recovery validation against **{$backup->filename}**",
            $backup,
        );

        return view('admin.backups.validate', [
            'backup' => $backup,
            'inspection' => $inspection,
            'error' => $error,
            'command' => sprintf('php artisan backup:restore %s', escapeshellarg((string) $backup->filename)),
        ]);
    }

    public function destroy(Backup $backup): RedirectResponse
    {
        $name = $backup->filename ?? "#{$backup->id}";

        if ($backup->filename) {
            Storage::disk($backup->disk)->delete($backup->filename);
        }

        $backup->delete();

        ActivityLog::record('backup.deleted', "deleted backup archive **{$name}**");

        return back()->with('status', "Backup {$name} deleted.");
    }

    /** @return array{used: int, count: int} */
    private function diskUsage(): array
    {
        $rows = Backup::where('status', Backup::STATUS_COMPLETED)->get(['size']);

        return ['used' => (int) $rows->sum('size'), 'count' => $rows->count()];
    }

}
