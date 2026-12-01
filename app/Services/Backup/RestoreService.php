<?php

namespace App\Services\Backup;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Restores archives. Used by the operator CLI (backup:restore) and by the
 * scheduled rehearsal (backup:verify-restore).
 *
 * This class never runs from an HTTP request. It uses the `pgsql_restore`
 * connection, whose role may CREATE DATABASE — a privilege the application's
 * own role deliberately lacks, so a compromise of the web tier cannot reach
 * these operations.
 *
 * Nothing is ever restored over the live database. A restore always builds a
 * brand new database and a brand new diagram directory; only after they pass
 * validation are they swapped in, and the previous pair is kept for rollback.
 */
class RestoreService
{
    public function __construct(private readonly BackupService $backups) {}

    /**
     * Read and authenticate an archive without changing anything.
     *
     * @return array{manifest: array<string, mixed>, validation: array{ok: bool, checks: list<array{label: string, ok: bool, detail: string}>}, parts: array<string, string>}
     */
    public function inspect(string $archivePath): array
    {
        if (! is_file($archivePath)) {
            throw new InvalidArgumentException("Archive not found: {$archivePath}");
        }

        $workspace = $this->workspace('inspect');

        try {
            $entries = $this->backups->listTar($archivePath, compressed: true);

            foreach ([BackupManifest::DATABASE_PART, BackupManifest::DIAGRAMS_PART, BackupManifest::MANIFEST_PART] as $part) {
                if (! in_array($part, $entries, true)) {
                    throw new RuntimeException("Archive is incomplete: {$part} is missing.");
                }
            }

            $manifestPath = $this->backups->extractPart($archivePath, BackupManifest::MANIFEST_PART, $workspace);
            $manifest = json_decode((string) file_get_contents($manifestPath), true);

            if (! is_array($manifest)) {
                throw new RuntimeException('manifest.json could not be parsed.');
            }

            $dumpPath = $this->backups->extractPart($archivePath, BackupManifest::DATABASE_PART, $workspace);
            $tarPath = $this->backups->extractPart($archivePath, BackupManifest::DIAGRAMS_PART, $workspace);

            $validation = BackupManifest::make()->validate(
                $manifest,
                hash_file('sha256', $dumpPath),
                hash_file('sha256', $tarPath),
            );

            return [
                'manifest' => $manifest,
                'validation' => $validation,
                'parts' => ['database' => $dumpPath, 'diagrams' => $tarPath],
            ];
        } finally {
            // inspect() is read-only; callers that need the parts use restore().
            File::deleteDirectory($workspace);
        }
    }

    /**
     * Build a new database and diagram directory from an archive.
     *
     * @return array{database: string, diagrams_path: string, report: list<string>}
     */
    public function restoreToNewTargets(string $archivePath, string $suffix): array
    {
        $workspace = $this->workspace('restore');
        $report = [];

        try {
            $inspection = $this->inspectInto($archivePath, $workspace);

            if (! $inspection['validation']['ok']) {
                $failed = collect($inspection['validation']['checks'])
                    ->reject(fn (array $c) => $c['ok'])
                    ->map(fn (array $c) => $c['label'].': '.$c['detail'])
                    ->implode('; ');

                throw new RuntimeException("Archive rejected. {$failed}");
            }

            $report[] = 'Archive authenticated (valid signature and checksums).';

            $database = $this->safeIdentifier($suffix);
            $diagramsPath = storage_path("app/private/diagrams-{$suffix}");

            $this->createDatabase($database);
            $report[] = "Created database {$database}.";

            $this->pgRestore($inspection['parts']['database'], $database);
            $report[] = 'Database dump restored.';

            File::ensureDirectoryExists($diagramsPath, 0750);
            $this->run(['tar', '-xf', $inspection['parts']['diagrams'], '-C', $diagramsPath]);
            $report[] = 'Diagram files extracted.';

            return ['database' => $database, 'diagrams_path' => $diagramsPath, 'report' => $report];
        } finally {
            File::deleteDirectory($workspace);
        }
    }

    /**
     * Prove the restored pair is usable before anything is switched over.
     *
     * @param  array<string, mixed>  $manifest
     * @return array{ok: bool, checks: list<array{label: string, ok: bool, detail: string}>}
     */
    public function validateRestored(string $database, string $diagramsPath, array $manifest): array
    {
        $checks = [];

        $required = ['users', 'clients', 'projects', 'services', 'service_connections', 'diagrams', 'migrations'];
        $present = $this->queryColumn($database,
            "SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename"
        );

        $missingTables = array_values(array_diff($required, $present));
        $checks[] = [
            'label' => 'Required tables present',
            'ok' => $missingTables === [],
            'detail' => $missingTables === []
                ? count($present).' tables restored'
                : 'Missing: '.implode(', ', $missingTables),
        ];

        // Row counts must match what the manifest recorded at dump time.
        $expectedCounts = $manifest['counts'] ?? [];
        $countMap = [
            'users' => 'SELECT count(*) FROM users',
            'projects' => 'SELECT count(*) FROM projects',
            'services' => 'SELECT count(*) FROM services',
            'service_connections' => 'SELECT count(*) FROM service_connections',
            'diagrams' => 'SELECT count(*) FROM diagrams',
        ];

        foreach ($countMap as $key => $sql) {
            if (! array_key_exists($key, $expectedCounts)) {
                continue;
            }

            if ($missingTables !== []) {
                break;
            }

            $actual = (int) ($this->queryColumn($database, $sql)[0] ?? -1);
            $expected = (int) $expectedCounts[$key];

            $checks[] = [
                'label' => "Row count: {$key}",
                'ok' => $actual === $expected,
                'detail' => $actual === $expected ? "{$actual} rows" : "expected {$expected}, found {$actual}",
            ];
        }

        // Every diagram row must point at a file that actually came back.
        if ($missingTables === []) {
            $paths = $this->queryColumn($database, 'SELECT file_path FROM diagrams');
            $missingFiles = [];

            foreach ($paths as $path) {
                $relative = preg_replace('#^diagrams/#', '', $path);

                if (! is_file(rtrim($diagramsPath, '/').'/'.$relative)) {
                    $missingFiles[] = $relative;
                }
            }

            $checks[] = [
                'label' => 'Database-to-file references',
                'ok' => $missingFiles === [],
                'detail' => $missingFiles === []
                    ? count($paths).' diagram files resolve'
                    : count($missingFiles).' missing (e.g. '.implode(', ', array_slice($missingFiles, 0, 3)).')',
            ];

            $fileCount = count(glob(rtrim($diagramsPath, '/').'/*/*') ?: []);
            $expectedFiles = (int) ($manifest['diagram_files'] ?? 0);
            $checks[] = [
                'label' => 'Diagram file count',
                'ok' => $fileCount === $expectedFiles,
                'detail' => "{$fileCount} files restored, manifest recorded {$expectedFiles}",
            ];
        }

        return [
            'ok' => collect($checks)->every(fn (array $c) => $c['ok']),
            'checks' => $checks,
        ];
    }

    /**
     * Swap the validated database and directory in, keeping the originals.
     *
     * @return array{previous_database: string, previous_diagrams: string}
     */
    public function switchOver(string $newDatabase, string $newDiagramsPath): array
    {
        $live = config('database.connections.pgsql.database');
        $stamp = CarbonImmutable::now('UTC')->format('Ymd-His');
        $previousDatabase = $this->safeIdentifier("old-{$stamp}");

        // Renaming requires that nothing is connected to the database.
        $this->runPsql('postgres', sprintf(
            "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = %s AND pid <> pg_backend_pid()",
            $this->quoteLiteral($live)
        ));

        $this->runPsql('postgres', sprintf('ALTER DATABASE %s RENAME TO %s',
            $this->quoteIdentifier($live), $this->quoteIdentifier($previousDatabase)));

        $this->runPsql('postgres', sprintf('ALTER DATABASE %s RENAME TO %s',
            $this->quoteIdentifier($newDatabase), $this->quoteIdentifier($live)));

        $diagramsRoot = storage_path('app/private/diagrams');
        $previousDiagrams = storage_path("app/private/diagrams-old-{$stamp}");

        if (is_dir($diagramsRoot)) {
            File::moveDirectory($diagramsRoot, $previousDiagrams);
        }

        File::moveDirectory($newDiagramsPath, $diagramsRoot);

        return ['previous_database' => $previousDatabase, 'previous_diagrams' => $previousDiagrams];
    }

    public function dropDatabase(string $database): void
    {
        $this->runPsql('postgres', sprintf(
            'SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = %s AND pid <> pg_backend_pid()',
            $this->quoteLiteral($database)
        ));

        $this->runPsql('postgres', sprintf('DROP DATABASE IF EXISTS %s', $this->quoteIdentifier($database)));
    }

    /** True when operator credentials are configured. */
    public function hasOperatorCredentials(): bool
    {
        $config = config('database.connections.pgsql_restore');

        return ! empty($config['username']) && ! empty($config['password']);
    }

    // ------------------------------------------------------------------ //

    /** @return array{manifest: array<string, mixed>, validation: array<string, mixed>, parts: array<string, string>} */
    private function inspectInto(string $archivePath, string $workspace): array
    {
        $manifestPath = $this->backups->extractPart($archivePath, BackupManifest::MANIFEST_PART, $workspace);
        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        if (! is_array($manifest)) {
            throw new RuntimeException('manifest.json could not be parsed.');
        }

        $dumpPath = $this->backups->extractPart($archivePath, BackupManifest::DATABASE_PART, $workspace);
        $tarPath = $this->backups->extractPart($archivePath, BackupManifest::DIAGRAMS_PART, $workspace);

        return [
            'manifest' => $manifest,
            'validation' => BackupManifest::make()->validate(
                $manifest,
                hash_file('sha256', $dumpPath),
                hash_file('sha256', $tarPath),
            ),
            'parts' => ['database' => $dumpPath, 'diagrams' => $tarPath],
        ];
    }

    private function createDatabase(string $database): void
    {
        $appRole = config('database.connections.pgsql.username');

        $this->runPsql('postgres', sprintf(
            'CREATE DATABASE %s OWNER %s',
            $this->quoteIdentifier($database),
            $this->quoteIdentifier($appRole),
        ));
    }

    private function pgRestore(string $dumpPath, string $database): void
    {
        $config = $this->operatorConfig();
        $appRole = config('database.connections.pgsql.username');

        $this->run([
            'pg_restore',
            '--dbname='.$database,
            '--host='.$config['host'],
            '--port='.(string) $config['port'],
            '--username='.$config['username'],
            // SET ROLE to the application role so restored objects end up
            // owned by the account the app actually connects with.
            '--role='.$appRole,
            '--no-owner',
            '--no-privileges',
            '--exit-on-error',
            '--single-transaction',
            $dumpPath,
        ], ['PGPASSWORD' => (string) $config['password']]);
    }

    /** @return list<string> */
    private function queryColumn(string $database, string $sql): array
    {
        $process = $this->runPsql($database, $sql, tuplesOnly: true);

        return collect(explode("\n", $process->getOutput()))
            ->map(fn (string $line) => trim($line))
            ->filter(fn (string $line) => $line !== '')
            ->values()
            ->all();
    }

    private function runPsql(string $database, string $sql, bool $tuplesOnly = false): Process
    {
        $config = $this->operatorConfig();

        $command = [
            'psql',
            '--host='.$config['host'],
            '--port='.(string) $config['port'],
            '--username='.$config['username'],
            '--dbname='.$database,
            '--no-password',
            '-v', 'ON_ERROR_STOP=1',
        ];

        if ($tuplesOnly) {
            $command[] = '-tA';
        }

        $command[] = '-c';
        $command[] = $sql;

        return $this->run($command, ['PGPASSWORD' => (string) $config['password']]);
    }

    /** @return array<string, mixed> */
    private function operatorConfig(): array
    {
        $config = config('database.connections.pgsql_restore');

        if (empty($config['username']) || empty($config['password'])) {
            throw new RuntimeException(
                "Operator database credentials are not set.\n"
                ."Export DB_RESTORE_USERNAME and DB_RESTORE_PASSWORD in the operator's shell before running this command.\n"
                .'They are intentionally absent from .env so the web application cannot perform restores.'
            );
        }

        return $config;
    }

    /** Build a database name we control entirely — never interpolate user input. */
    private function safeIdentifier(string $suffix): string
    {
        $base = config('database.connections.pgsql.database');
        $name = $base.'_'.preg_replace('/[^a-z0-9_]/i', '_', $suffix);

        if (! preg_match('/^[a-z_][a-z0-9_]{0,62}$/i', $name)) {
            throw new InvalidArgumentException("Refusing to use unsafe database name: {$name}");
        }

        return strtolower($name);
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }

    private function quoteLiteral(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }

    private function workspace(string $kind): string
    {
        $path = storage_path('app/backup-staging/'.$kind.'-'.bin2hex(random_bytes(5)));
        File::ensureDirectoryExists($path, 0750);

        return $path;
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $env
     */
    private function run(array $command, array $env = []): Process
    {
        $process = new Process($command, null, $env ?: null, null, (float) config('ayilarc.backup.timeout'));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        return $process;
    }
}
