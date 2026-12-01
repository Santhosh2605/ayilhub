<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Client;
use App\Models\Diagram;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use App\Services\Backup\BackupService;
use App\Services\Backup\RestoreService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

/**
 * Proves a backup can actually bring data back — database rows *and* the
 * diagram files they point at.
 *
 * This is the only test that exercises real pg_dump/pg_restore against a real
 * PostgreSQL server, so it needs a live database and operator credentials:
 *
 *   export DB_RESTORE_USERNAME=ayilarc_restore
 *   export DB_RESTORE_PASSWORD=...
 *   php artisan test --filter=BackupRestoreEndToEnd
 *
 * It skips cleanly when those are absent, so CI without PostgreSQL stays green.
 */
class BackupRestoreEndToEndTest extends TestCase
{
    private string $diagramsRoot;

    private array $scratchDatabases = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Real PostgreSQL, isolated database — not the in-memory SQLite the
        // rest of the suite uses. Configure before probing, because
        // phpunit.xml points DB_DATABASE at :memory:.
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.host' => env('DB_HOST', '127.0.0.1'),
            'database.connections.pgsql.port' => env('DB_PORT', '5432'),
            'database.connections.pgsql.database' => 'ayilarc_test',
            'database.connections.pgsql.username' => env('DB_USERNAME', 'ayilarc'),
            'database.connections.pgsql.password' => env('DB_PASSWORD', 'ayilarc_app_pw'),
        ]);

        DB::purge('pgsql');

        $this->skipUnlessPostgresAvailable();

        Artisan::call('migrate:fresh', ['--force' => true]);

        // Real on-disk storage so tar actually has something to archive.
        $this->diagramsRoot = storage_path('app/testing-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($this->diagramsRoot.'/diagrams', 0750);

        config([
            'filesystems.disks.e2e' => ['driver' => 'local', 'root' => $this->diagramsRoot, 'throw' => true],
            'ayilarc.uploads.disk' => 'e2e',
            'filesystems.disks.e2e_backups' => ['driver' => 'local', 'root' => $this->diagramsRoot.'/backups', 'throw' => true],
            'ayilarc.backup.disk' => 'e2e_backups',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->scratchDatabases as $database) {
            try {
                app(RestoreService::class)->dropDatabase($database);
            } catch (\Throwable) {
                // Best effort — the test already reported its result.
            }
        }

        if (isset($this->diagramsRoot)) {
            File::deleteDirectory($this->diagramsRoot);
        }

        parent::tearDown();
    }

    private function skipUnlessPostgresAvailable(): void
    {
        if (! (new ExecutableFinder)->find('pg_dump')) {
            $this->markTestSkipped('pg_dump is not installed.');
        }

        if (! env('DB_RESTORE_USERNAME') || ! env('DB_RESTORE_PASSWORD')) {
            $this->markTestSkipped('Operator credentials (DB_RESTORE_USERNAME/PASSWORD) are not set.');
        }

        try {
            DB::connection('pgsql')->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('PostgreSQL is not reachable: '.$e->getMessage());
        }
    }

    /** @return array{project: Project, diagrams: list<Diagram>} */
    private function seedData(int $diagramCount = 3): array
    {
        $type = ProjectType::create(['name' => 'Client Portal', 'slug' => 'client-portal', 'color' => 'violet']);
        $client = Client::create(['name' => 'Northwind Trading', 'code' => 'AH-NWT']);
        $user = User::factory()->create(['role' => 'architect']);

        $project = Project::create([
            'client_id' => $client->id,
            'project_type_id' => $type->id,
            'owner_id' => $user->id,
            'name' => 'Meridian Client Portal',
            'code' => 'AH-NWT-001',
            'environment' => 'production',
            'status' => 'active',
        ]);

        $disk = Storage::disk('e2e');
        $diagrams = [];

        for ($i = 1; $i <= $diagramCount; $i++) {
            $path = "diagrams/{$project->id}/".str()->uuid().'.svg';
            $contents = "<svg xmlns='http://www.w3.org/2000/svg'><text>diagram {$i}</text></svg>";
            $disk->put($path, $contents);

            $diagrams[] = Diagram::create([
                'project_id' => $project->id,
                'uploaded_by' => $user->id,
                'title' => "Diagram {$i}",
                'diagram_type' => 'solution',
                'version' => "v{$i}.0",
                'file_path' => $path,
                'original_name' => "diagram-{$i}.svg",
                'extension' => 'svg',
                'mime_type' => 'image/svg+xml',
                'file_size' => strlen($contents),
                'checksum' => hash('sha256', $contents),
            ]);
        }

        return ['project' => $project, 'diagrams' => $diagrams];
    }

    public function test_a_backup_restores_both_database_records_and_diagram_files(): void
    {
        $seed = $this->seedData(3);
        $originalContents = Storage::disk('e2e')->get($seed['diagrams'][0]->file_path);

        // ---- 1. create a real archive ---------------------------------
        $backup = Backup::create(['status' => Backup::STATUS_RUNNING, 'trigger' => 'manual', 'tier' => 'daily']);
        $result = app(BackupService::class)->create($backup);

        $archivePath = Storage::disk('e2e_backups')->path($result['filename']);
        $this->assertFileExists($archivePath);
        $this->assertSame(3, $result['manifest']['counts']['diagrams']);
        $this->assertSame(3, $result['manifest']['diagram_files']);
        $this->assertTrue($result['manifest']['consistency']['complete']);

        // ---- 2. destroy data ------------------------------------------
        Diagram::query()->forceDelete();
        Project::query()->forceDelete();
        File::deleteDirectory($this->diagramsRoot.'/diagrams');

        $this->assertSame(0, Project::count());
        $this->assertSame(0, Diagram::count());

        // ---- 3. restore into new targets ------------------------------
        $restore = app(RestoreService::class);
        $restored = $restore->restoreToNewTargets($archivePath, 'e2e_'.bin2hex(random_bytes(3)));
        $this->scratchDatabases[] = $restored['database'];

        // ---- 4. the rows are back -------------------------------------
        $validation = $restore->validateRestored(
            $restored['database'],
            $restored['diagrams_path'],
            $result['manifest'],
        );

        $failed = collect($validation['checks'])->reject(fn ($c) => $c['ok'])->pluck('label')->implode(', ');
        $this->assertTrue($validation['ok'], "Post-restore validation failed: {$failed}");

        // ---- 5. the files are back, byte for byte ---------------------
        $relative = preg_replace('#^diagrams/#', '', $seed['diagrams'][0]->file_path);
        $restoredFile = rtrim($restored['diagrams_path'], '/').'/'.$relative;

        $this->assertFileExists($restoredFile);
        $this->assertSame($originalContents, file_get_contents($restoredFile));

        File::deleteDirectory($restored['diagrams_path']);
    }

    public function test_a_tampered_archive_is_refused_and_nothing_is_created(): void
    {
        $this->seedData(1);

        $backup = Backup::create(['status' => Backup::STATUS_RUNNING, 'trigger' => 'manual', 'tier' => 'daily']);
        $result = app(BackupService::class)->create($backup);
        $archivePath = Storage::disk('e2e_backups')->path($result['filename']);

        // Repack with an altered dump but the original manifest.
        $work = $this->diagramsRoot.'/tamper';
        File::ensureDirectoryExists($work);
        (new \Symfony\Component\Process\Process(['tar', '-xzf', $archivePath, '-C', $work]))->mustRun();
        File::append($work.'/database.dump', 'corruption');
        (new \Symfony\Component\Process\Process(
            ['tar', '-czf', $archivePath, '-C', $work, 'database.dump', 'diagrams.tar', 'manifest.json']
        ))->mustRun();

        $before = $this->listDatabases();

        $this->expectException(\RuntimeException::class);

        try {
            app(RestoreService::class)->restoreToNewTargets($archivePath, 'e2e_tamper');
        } finally {
            // A rejected archive must not have created anything.
            $this->assertSame($before, $this->listDatabases());
        }
    }

    public function test_a_backup_is_refused_when_a_referenced_file_is_missing(): void
    {
        $seed = $this->seedData(2);

        // Simulate drift: the row survives, the file does not.
        Storage::disk('e2e')->delete($seed['diagrams'][0]->file_path);

        $backup = Backup::create(['status' => Backup::STATUS_RUNNING, 'trigger' => 'manual', 'tier' => 'daily']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/missing from storage/');

        app(BackupService::class)->create($backup);
    }

    public function test_a_damaged_state_can_still_be_captured_with_allow_inconsistent(): void
    {
        $seed = $this->seedData(2);
        Storage::disk('e2e')->delete($seed['diagrams'][0]->file_path);

        $backup = Backup::create(['status' => Backup::STATUS_RUNNING, 'trigger' => 'manual', 'tier' => 'daily']);
        $result = app(BackupService::class)->create($backup, allowInconsistent: true);

        // The archive exists, and is honest about what is wrong with it.
        $this->assertFileExists(Storage::disk('e2e_backups')->path($result['filename']));
        $this->assertFalse($result['manifest']['consistency']['complete']);
        $this->assertSame(1, $result['manifest']['consistency']['missing_file_count']);
    }

    /** @return list<string> */
    private function listDatabases(): array
    {
        return collect(DB::connection('pgsql')->select('SELECT datname FROM pg_database ORDER BY datname'))
            ->pluck('datname')
            ->all();
    }
}
