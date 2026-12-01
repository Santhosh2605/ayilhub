<?php

namespace Tests\Feature;

use App\Jobs\CreateBackupJob;
use App\Models\Backup;
use App\Models\User;
use App\Services\Backup\BackupManifest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'administrator', 'is_active' => true]);
    }

    private function architect(): User
    {
        return User::factory()->create(['role' => 'architect', 'is_active' => true]);
    }

    // ---------------------------------------------------------- access ----

    public function test_guests_cannot_reach_the_backup_screens(): void
    {
        $this->get(route('admin.backups.index'))->assertRedirect(route('login'));
    }

    public function test_only_administrators_may_view_or_create_backups(): void
    {
        Queue::fake();

        $this->actingAs($this->architect())->get(route('admin.backups.index'))->assertForbidden();
        $this->actingAs($this->architect())->post(route('admin.backups.store'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.backups.index'))->assertOk();
    }

    // ------------------------------------------------------ async + UI ----

    public function test_creating_a_backup_queues_a_job_rather_than_running_inline(): void
    {
        Queue::fake();

        $this->actingAs($this->admin())->post(route('admin.backups.store'))->assertRedirect();

        $backup = Backup::sole();
        $this->assertSame(Backup::STATUS_PENDING, $backup->status);
        $this->assertSame('manual', $backup->trigger);

        Queue::assertPushed(CreateBackupJob::class, fn (CreateBackupJob $job) => $job->backupId === $backup->id);
    }

    public function test_a_second_backup_is_refused_while_one_is_in_progress(): void
    {
        Queue::fake();

        Backup::create(['status' => Backup::STATUS_RUNNING, 'trigger' => 'scheduled', 'tier' => 'daily']);

        $this->actingAs($this->admin())->post(route('admin.backups.store'))
            ->assertRedirect()
            ->assertSessionHas('status', 'A backup is already in progress.');

        $this->assertSame(1, Backup::count());
        Queue::assertNothingPushed();
    }

    public function test_an_incomplete_backup_cannot_be_downloaded(): void
    {
        $backup = Backup::create(['status' => Backup::STATUS_FAILED, 'trigger' => 'manual', 'tier' => 'daily']);

        $this->actingAs($this->admin())->get(route('admin.backups.download', $backup))->assertNotFound();
    }

    public function test_a_completed_backup_whose_file_is_gone_cannot_be_downloaded(): void
    {
        Storage::fake('backups');

        $backup = Backup::create([
            'status' => Backup::STATUS_COMPLETED,
            'trigger' => 'manual',
            'tier' => 'daily',
            'filename' => 'ayilarc-missing.tar.gz',
            'disk' => 'backups',
        ]);

        $this->actingAs($this->admin())->get(route('admin.backups.download', $backup))->assertNotFound();
    }

    // -------------------------------------------------- manifest trust ----

    public function test_a_manifest_signed_by_this_installation_validates(): void
    {
        $manifest = BackupManifest::make()->sign(['format_version' => 1, 'counts' => ['projects' => 3]]);

        $this->assertTrue(BackupManifest::make()->verifySignature($manifest));
    }

    public function test_editing_any_field_invalidates_the_signature(): void
    {
        $manifest = BackupManifest::make()->sign(['format_version' => 1, 'counts' => ['projects' => 3]]);
        $manifest['counts']['projects'] = 9999;

        $this->assertFalse(BackupManifest::make()->verifySignature($manifest));
    }

    public function test_an_archive_signed_with_another_key_is_rejected(): void
    {
        // An attacker can recompute checksums; they cannot forge the HMAC.
        $foreign = (new BackupManifest('attacker-key'))->sign(['format_version' => 1]);

        $this->assertFalse(BackupManifest::make()->verifySignature($foreign));
    }

    public function test_an_unsigned_manifest_is_rejected(): void
    {
        $this->assertFalse(BackupManifest::make()->verifySignature(['format_version' => 1]));
    }

    public function test_validation_rejects_a_checksum_mismatch(): void
    {
        $manifest = BackupManifest::make()->sign([
            'format_version' => 1,
            'database' => ['driver' => 'pgsql'],
            'application' => ['last_migration' => 'x'],
            'parts' => [
                BackupManifest::DATABASE_PART => ['sha256' => str_repeat('a', 64)],
                BackupManifest::DIAGRAMS_PART => ['sha256' => str_repeat('b', 64)],
            ],
        ]);

        $result = BackupManifest::make()->validate($manifest, str_repeat('c', 64), str_repeat('b', 64));

        $this->assertFalse($result['ok']);
        $this->assertContains('database.dump checksum', array_column($result['checks'], 'label'));
    }

    public function test_an_unsupported_format_version_is_rejected(): void
    {
        $manifest = BackupManifest::make()->sign([
            'format_version' => 99,
            'database' => ['driver' => 'pgsql'],
            'application' => ['last_migration' => 'x'],
        ]);

        $this->assertFalse(BackupManifest::make()->validate($manifest)['ok']);
    }

    // ------------------------------------------------------- retention ----

    private function completed(string $tier, int $daysAgo, string $verification = 'unverified'): Backup
    {
        $backup = Backup::create([
            'status' => Backup::STATUS_COMPLETED,
            'trigger' => 'scheduled',
            'tier' => $tier,
            'filename' => "ayilarc-{$tier}-{$daysAgo}.tar.gz",
            'disk' => 'backups',
            'verification_status' => $verification,
            'verified_at' => $verification === 'verified' ? now()->subDays($daysAgo) : null,
        ]);

        $backup->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        return $backup;
    }

    public function test_retention_keeps_the_configured_number_of_each_tier(): void
    {
        Storage::fake('backups');
        config(['ayilarc.backup.retention.daily' => 3, 'ayilarc.backup.retention.weekly' => 2]);

        foreach (range(1, 6) as $d) {
            $this->completed('daily', $d);
        }
        foreach ([7, 14, 21, 28] as $d) {
            $this->completed('weekly', $d);
        }

        $this->artisan('backup:prune')->assertSuccessful();

        $this->assertSame(3, Backup::where('tier', 'daily')->count());
        $this->assertSame(2, Backup::where('tier', 'weekly')->count());
    }

    public function test_retention_never_deletes_the_most_recent_or_the_last_verified_archive(): void
    {
        Storage::fake('backups');
        config(['ayilarc.backup.retention.daily' => 1, 'ayilarc.backup.retention.weekly' => 0]);

        $oldVerified = $this->completed('weekly', 90, 'verified');
        $newest = $this->completed('daily', 0);

        $this->artisan('backup:prune')->assertSuccessful();

        $this->assertModelExists($newest->fresh());
        $this->assertModelExists($oldVerified->fresh(), 'the last verified archive must survive retention');
    }

    public function test_retention_dry_run_changes_nothing(): void
    {
        Storage::fake('backups');
        config(['ayilarc.backup.retention.daily' => 1, 'ayilarc.backup.retention.weekly' => 0]);

        foreach (range(1, 4) as $d) {
            $this->completed('daily', $d);
        }

        $this->artisan('backup:prune --dry-run')->assertSuccessful();

        $this->assertSame(4, Backup::count());
    }

    public function test_the_archive_file_is_deleted_along_with_the_record(): void
    {
        Storage::fake('backups');
        config(['ayilarc.backup.retention.daily' => 1, 'ayilarc.backup.retention.weekly' => 0]);

        $keep = $this->completed('daily', 1);
        $drop = $this->completed('daily', 10);

        Storage::disk('backups')->put($keep->filename, 'x');
        Storage::disk('backups')->put($drop->filename, 'x');

        $this->artisan('backup:prune')->assertSuccessful();

        Storage::disk('backups')->assertExists($keep->filename);
        Storage::disk('backups')->assertMissing($drop->filename);
    }
}
