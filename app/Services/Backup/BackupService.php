<?php

namespace App\Services\Backup;

use App\Models\Backup;
use App\Models\Diagram;
use App\Models\Project;
use App\Models\Service;
use App\Models\ServiceConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Creates and inspects backup archives.
 *
 * ──────────────────────────────────────────────────────────────────────────
 * Point-in-time consistency
 * ──────────────────────────────────────────────────────────────────────────
 * A database dump taken at T and a file copy taken at T+n are not
 * automatically consistent. Three properties make them consistent here:
 *
 *  1. pg_dump is itself atomic. It runs in a REPEATABLE READ snapshot, so
 *     database.dump is a single consistent instant, T.
 *
 *  2. Diagram files are write-once. Uploads are stored under a fresh UUID
 *     and a row is created only afterwards, so every file referenced by a
 *     row already existed before that row was committed — therefore before
 *     T. Files are never modified in place; a new revision is a new file.
 *
 *  3. Deletion is excluded for the duration. Everything that can remove a
 *     file (diagram pruning, permanent delete from the recycle bin) must
 *     hold the same lock this service holds, so nothing disappears between
 *     the dump and the tar.
 *
 * Given (1)-(3), the tar taken after T is a superset of the files the dump
 * references. Files added after T are harmless extras. The job then proves
 * the property rather than trusting it: every file referenced by a row
 * created at or before T must be present in the tar, or the backup fails.
 */
class BackupService
{
    public const LOCK_KEY = 'archhub:backup-retention';

    /**
     * Tables whose schema is backed up but whose rows are not.
     *
     * Restoring these does active harm: `jobs` would replay queued work from
     * the moment of the dump, `cache_locks` resurrects mutexes that block new
     * backups, and `sessions` would reinstate logins that should have ended.
     * None of it is business data.
     */
    public const VOLATILE_TABLES = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'];

    /**
     * Build an archive and return the metadata to persist.
     *
     * @return array{filename: string, size: int, checksum: string, manifest: array<string, mixed>}
     */
    public function create(Backup $backup, bool $allowInconsistent = false): array
    {
        $disk = Storage::disk(config('archhub.backup.disk'));
        $timestamp = CarbonImmutable::now('UTC');
        $slug = $timestamp->format('Y-m-d-His');

        // Staging directory: the archive only becomes visible to the UI once
        // it is complete and validated, so a crash can never leave a
        // half-written file that looks restorable.
        $staging = storage_path('app/backup-staging/'.$slug.'-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($staging, 0750);

        try {
            $dumpPath = $staging.'/'.BackupManifest::DATABASE_PART;
            $tarPath = $staging.'/'.BackupManifest::DIAGRAMS_PART;

            // T — the instant the dump snapshot is taken.
            $snapshotAt = CarbonImmutable::now('UTC');
            $this->dumpDatabase($dumpPath);

            $fileCount = $this->archiveDiagrams($tarPath);

            // Prove, don't assume (property 3 above).
            $missingFiles = $this->findFilesMissingFromTar($tarPath, $snapshotAt);

            if ($missingFiles !== [] && ! $allowInconsistent) {
                throw new RuntimeException(sprintf(
                    'Backup aborted: %d diagram file(s) referenced by the database are missing from storage (e.g. %s). '
                    .'The archive would restore rows pointing at files that do not exist. '
                    .'Use --allow-inconsistent to capture the damaged state anyway.',
                    count($missingFiles),
                    implode(', ', array_slice($missingFiles, 0, 3))
                ));
            }

            $manifest = BackupManifest::make()->sign([
                'format_version' => config('archhub.backup.format_version'),
                'created_at' => $timestamp->toIso8601String(),
                'snapshot_at' => $snapshotAt->toIso8601String(),
                'trigger' => $backup->trigger,
                'tier' => $backup->tier,
                'application' => [
                    'name' => config('app.name'),
                    'laravel' => app()->version(),
                    'php' => PHP_VERSION,
                    'last_migration' => $this->lastMigration(),
                ],
                'database' => [
                    'driver' => DB::connection()->getDriverName(),
                    'server_version' => $this->serverVersion(),
                    'name' => DB::connection()->getDatabaseName(),
                    'excluded_table_data' => self::VOLATILE_TABLES,
                ],
                'counts' => $this->rowCounts(),
                'diagram_files' => $fileCount,
                // Recorded, not hidden: an archive taken from a damaged system
                // must declare that some rows have no file behind them.
                'consistency' => [
                    'complete' => $missingFiles === [],
                    'missing_files' => array_slice($missingFiles, 0, 50),
                    'missing_file_count' => count($missingFiles),
                ],
                'parts' => [
                    BackupManifest::DATABASE_PART => [
                        'bytes' => filesize($dumpPath),
                        'sha256' => hash_file('sha256', $dumpPath),
                    ],
                    BackupManifest::DIAGRAMS_PART => [
                        'bytes' => filesize($tarPath),
                        'sha256' => hash_file('sha256', $tarPath),
                    ],
                ],
            ]);

            File::put(
                $staging.'/'.BackupManifest::MANIFEST_PART,
                json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
            );

            $filename = "archhub-{$slug}.tar.gz";
            $finalTmp = $staging.'/'.$filename;

            $this->run([
                'tar', '-czf', $finalTmp, '-C', $staging,
                BackupManifest::DATABASE_PART,
                BackupManifest::DIAGRAMS_PART,
                BackupManifest::MANIFEST_PART,
            ]);

            // Read it back before publishing: a tar we cannot list is not a backup.
            $this->assertArchiveReadable($finalTmp);

            $disk->makeDirectory('');
            $stream = fopen($finalTmp, 'rb');
            $disk->writeStream($filename, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            return [
                'filename' => $filename,
                'size' => $disk->size($filename),
                'checksum' => hash_file('sha256', $finalTmp),
                'manifest' => $manifest,
            ];
        } finally {
            File::deleteDirectory($staging);
        }
    }

    private function dumpDatabase(string $target): void
    {
        $config = config('database.connections.'.config('database.default'));

        if (($config['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException(
                'Backups require PostgreSQL. Current driver: '.($config['driver'] ?? 'unknown')
            );
        }

        $command = [
            'pg_dump',
            '--format=custom',
            '--no-owner',
            '--no-privileges',
            '--host='.$config['host'],
            '--port='.(string) $config['port'],
            '--username='.$config['username'],
            '--dbname='.$config['database'],
            '--file='.$target,
        ];

        foreach (self::VOLATILE_TABLES as $table) {
            $command[] = '--exclude-table-data='.$table;
        }

        $this->run($command, [
            // Supplied through the process environment, never as an argument:
            // arguments are visible to any user running `ps`.
            'PGPASSWORD' => (string) $config['password'],
        ]);
    }

    /** @return int number of diagram files archived */
    private function archiveDiagrams(string $target): int
    {
        $root = Storage::disk(config('archhub.uploads.disk'))->path('diagrams');

        if (! is_dir($root)) {
            // No uploads yet — still emit a valid (empty) tar so the archive
            // layout is identical in every case.
            File::ensureDirectoryExists($root, 0750);
        }

        $this->run(['tar', '-cf', $target, '-C', $root, '.']);

        return count($this->listTar($target));
    }

    /**
     * Every file referenced by a row that existed at the dump snapshot must
     * be inside the tar. Rows created after the snapshot are ignored: they
     * are not in the dump either.
     *
     * @return list<string> relative paths that are referenced but absent
     */
    private function findFilesMissingFromTar(string $tarPath, CarbonImmutable $snapshotAt): array
    {
        $inTar = collect($this->listTar($tarPath))
            ->map(fn (string $entry) => ltrim($entry, './'))
            ->flip();

        return Diagram::withTrashed()
            ->where('created_at', '<=', $snapshotAt)
            ->pluck('file_path')
            ->map(fn (string $path) => preg_replace('#^diagrams/#', '', $path))
            ->reject(fn (string $relative) => $inTar->has($relative))
            ->values()
            ->all();
    }

    private function assertArchiveReadable(string $path): void
    {
        $entries = $this->listTar($path, compressed: true);

        $required = [
            BackupManifest::DATABASE_PART,
            BackupManifest::DIAGRAMS_PART,
            BackupManifest::MANIFEST_PART,
        ];

        foreach ($required as $part) {
            if (! in_array($part, $entries, true)) {
                throw new RuntimeException("Archive validation failed: {$part} is missing from the tarball.");
            }
        }
    }

    /** @return list<string> */
    public function listTar(string $path, bool $compressed = false): array
    {
        $process = $this->run(array_filter(['tar', $compressed ? '-tzf' : '-tf', $path]));

        return collect(explode("\n", $process->getOutput()))
            ->map(fn (string $line) => trim($line))
            ->filter(fn (string $line) => $line !== '' && ! str_ends_with($line, '/'))
            ->values()
            ->all();
    }

    /** Extract a single member of the outer archive to a path. */
    public function extractPart(string $archive, string $part, string $intoDirectory): string
    {
        File::ensureDirectoryExists($intoDirectory, 0750);
        $this->run(['tar', '-xzf', $archive, '-C', $intoDirectory, $part]);

        $path = rtrim($intoDirectory, '/').'/'.$part;

        if (! is_file($path)) {
            throw new RuntimeException("Could not extract {$part} from the archive.");
        }

        return $path;
    }

    /** @return array<string, mixed> */
    public function readManifest(string $archive): array
    {
        $dir = storage_path('app/backup-staging/read-'.bin2hex(random_bytes(4)));

        try {
            $path = $this->extractPart($archive, BackupManifest::MANIFEST_PART, $dir);
            $manifest = json_decode((string) file_get_contents($path), true);

            if (! is_array($manifest)) {
                throw new RuntimeException('manifest.json is not valid JSON.');
            }

            return $manifest;
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** @return array<string, int> */
    public function rowCounts(): array
    {
        return [
            'users' => User::count(),
            'projects' => Project::withTrashed()->count(),
            'services' => Service::count(),
            'service_connections' => ServiceConnection::count(),
            'diagrams' => Diagram::withTrashed()->count(),
        ];
    }

    public function lastMigration(): ?string
    {
        return DB::table('migrations')->orderByDesc('id')->value('migration');
    }

    private function serverVersion(): string
    {
        try {
            return (string) DB::selectOne('SHOW server_version')->server_version;
        } catch (\Throwable) {
            return 'unknown';
        }
    }

    /**
     * Run an external command.
     *
     * Always an argument array — never a concatenated shell string — so no
     * value can be interpreted as shell syntax.
     *
     * @param  list<string>  $command
     * @param  array<string, string>  $env
     */
    private function run(array $command, array $env = []): Process
    {
        $process = new Process($command, null, $env ?: null, null, (float) config('archhub.backup.timeout'));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        return $process;
    }
}
