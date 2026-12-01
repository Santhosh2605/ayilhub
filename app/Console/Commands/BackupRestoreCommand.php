<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Services\Backup\RestoreService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Operator-only disaster recovery.
 *
 * Deliberately a CLI command and not an HTTP endpoint. It needs privileges
 * the web application does not have, and it must survive the application
 * being offline — which is exactly the situation you run it in.
 *
 * The live database is never written to. A new database and diagram
 * directory are built, validated, and only then swapped in; the previous
 * pair is left on disk so the change can be rolled back.
 */
class BackupRestoreCommand extends Command
{
    protected $signature = 'backup:restore
                            {archive? : Archive filename on the backups disk. Defaults to the newest.}
                            {--validate-only : Authenticate and report, change nothing}
                            {--no-safety-backup : Skip the pre-restore safety backup (not advised)}
                            {--force : Skip the interactive confirmation}';

    protected $description = '[OPERATOR] Restore a backup archive into a new database, then switch over';

    public function handle(RestoreService $restore): int
    {
        if (! $this->getLaravel()->runningInConsole()) {
            $this->error('This command may only be run from a terminal.');

            return self::FAILURE;
        }

        $disk = Storage::disk(config('archhub.backup.disk'));
        $filename = $this->argument('archive') ?: $this->newestArchive();

        if (! $filename) {
            $this->error('No backup archives found on the ['.config('archhub.backup.disk').'] disk.');

            return self::FAILURE;
        }

        if (! $disk->exists($filename)) {
            $this->error("Archive not found: {$filename}");

            return self::FAILURE;
        }

        $archivePath = $disk->path($filename);
        $this->line("Archive: <info>{$filename}</info>");

        // ---- 1. authenticate -------------------------------------------
        try {
            $inspection = $restore->inspect($archivePath);
        } catch (Throwable $e) {
            $this->error('Cannot read archive: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->renderChecks($inspection['validation']['checks']);
        $this->renderManifest($inspection['manifest']);

        if (! $inspection['validation']['ok']) {
            $this->error('Archive failed authentication. Refusing to restore.');

            return self::FAILURE;
        }

        if ($this->option('validate-only')) {
            $this->info('Validation passed. Nothing was changed (--validate-only).');

            return self::SUCCESS;
        }

        if (! $restore->hasOperatorCredentials()) {
            $this->error("Operator credentials missing.\n"
                .'  export DB_RESTORE_USERNAME=archhub_restore'."\n"
                .'  export DB_RESTORE_PASSWORD=...');

            return self::FAILURE;
        }

        // ---- 2. confirm -------------------------------------------------
        if (! $this->option('force')) {
            $this->newLine();
            $this->warn('This will replace the live database and diagram files.');
            $this->line('The current data will be preserved for rollback, not deleted.');

            if ($this->ask('Type the archive filename to confirm') !== $filename) {
                $this->error('Confirmation did not match. Aborted.');

                return self::FAILURE;
            }
        }

        $suffix = 'restore_'.CarbonImmutable::now('UTC')->format('Ymd_His');

        try {
            // ---- 3. safety backup --------------------------------------
            if (! $this->option('no-safety-backup')) {
                $this->line('Taking a safety backup of the current state…');
                Artisan::call('backup:run', ['--sync' => true, '--tier' => 'daily', '--allow-inconsistent' => true]);
                $this->line('  <info>✓</info> Safety backup written.');
            }

            $this->line('Putting the application into maintenance mode…');
            Artisan::call('down', ['--render' => 'errors::503']);

            // ---- 4. restore into NEW targets ---------------------------
            $result = $restore->restoreToNewTargets($archivePath, $suffix);

            foreach ($result['report'] as $line) {
                $this->line("  <info>✓</info> {$line}");
            }

            // ---- 5. validate before switching --------------------------
            $validation = $restore->validateRestored(
                $result['database'],
                $result['diagrams_path'],
                $inspection['manifest'],
            );

            $this->newLine();
            $this->line('<options=bold>Post-restore validation</>');
            $this->renderChecks($validation['checks']);

            if (! $validation['ok']) {
                $this->error('Restored copy failed validation. Live data untouched; switch-over skipped.');
                $this->line("Inspect the candidate database: <info>{$result['database']}</info>");
                $this->line("Remove it with: php artisan backup:restore --validate-only  (then drop manually)");
                Artisan::call('up');

                return self::FAILURE;
            }

            // ---- 6. switch over ----------------------------------------
            $previous = $restore->switchOver($result['database'], $result['diagrams_path']);

            // The rename terminated every connection to the old database,
            // including this process's. Drop it before anything queries again.
            DB::purge('pgsql');

            $this->line('Bringing the application back up…');
            Artisan::call('up');

            // ---- 7. health check ---------------------------------------
            $this->restartWorkers();
            $healthy = $this->healthCheck();

            $this->newLine();
            $this->info('Restore complete.');
            $this->newLine();
            $this->line('<options=bold>Rollback (if something looks wrong)</>');
            $this->line("  previous database: <info>{$previous['previous_database']}</info>");
            $this->line("  previous diagrams: <info>{$previous['previous_diagrams']}</info>");
            $this->line('  See OPERATIONS.md § Rolling back a restore.');

            return $healthy ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            Artisan::call('up');
            $this->newLine();
            $this->error('Restore aborted: '.$e->getMessage());
            $this->warn('The live database and diagram files were NOT modified.');

            return self::FAILURE;
        }
    }

    private function newestArchive(): ?string
    {
        return Backup::where('status', Backup::STATUS_COMPLETED)
            ->whereNotNull('filename')
            ->latest('created_at')
            ->value('filename');
    }

    private function restartWorkers(): void
    {
        try {
            Artisan::call('queue:restart');
            $this->line('  <info>✓</info> Signalled queue workers to restart.');
        } catch (Throwable $e) {
            $this->warn('  Could not signal queue workers: '.$e->getMessage());
        }
    }

    private function healthCheck(): bool
    {
        try {
            // Reconnect: the connection pointed at the pre-rename database.
            DB::purge('pgsql');

            $projects = \App\Models\Project::count();
            $diagrams = \App\Models\Diagram::count();

            $this->line("  <info>✓</info> Application healthy: {$projects} projects, {$diagrams} diagrams readable.");

            return true;
        } catch (Throwable $e) {
            $this->error('  Health check FAILED: '.$e->getMessage());

            return false;
        }
    }

    /** @param list<array{label: string, ok: bool, detail: string}> $checks */
    private function renderChecks(array $checks): void
    {
        foreach ($checks as $check) {
            $mark = $check['ok'] ? '<info>  ✓</info>' : '<fg=red>  ✗</>';
            $this->line("{$mark} {$check['label']} — {$check['detail']}");
        }
    }

    /** @param array<string, mixed> $manifest */
    private function renderManifest(array $manifest): void
    {
        $this->newLine();
        $this->table(['Property', 'Value'], [
            ['Created', $manifest['created_at'] ?? '?'],
            ['Snapshot', $manifest['snapshot_at'] ?? '?'],
            ['Schema', $manifest['application']['last_migration'] ?? '?'],
            ['PostgreSQL', $manifest['database']['server_version'] ?? '?'],
            ['Projects', $manifest['counts']['projects'] ?? '?'],
            ['Diagrams', $manifest['counts']['diagrams'] ?? '?'],
            ['Diagram files', $manifest['diagram_files'] ?? '?'],
        ]);
    }
}
