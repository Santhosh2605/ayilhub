<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Diagram;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RecycleBinTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $type = ProjectType::create(['name' => 'Client Portal', 'slug' => 'client-portal', 'color' => 'violet']);
        $client = Client::create(['name' => 'Northwind Trading', 'code' => 'AH-NWT']);

        $this->project = Project::create([
            'client_id' => $client->id,
            'project_type_id' => $type->id,
            'name' => 'Meridian Client Portal',
            'code' => 'AH-NWT-001',
            'environment' => 'production',
            'status' => 'active',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'administrator', 'is_active' => true]);
    }

    private function architect(): User
    {
        return User::factory()->create(['role' => 'architect', 'is_active' => true]);
    }

    private function makeDiagram(string $title = 'Overview', ?string $path = null): Diagram
    {
        $path ??= 'diagrams/'.$this->project->id.'/'.str()->uuid().'.png';
        Storage::disk('local')->put($path, 'fake-png-bytes');

        return Diagram::create([
            'project_id' => $this->project->id,
            'title' => $title,
            'diagram_type' => 'solution',
            'version' => 'v1.0',
            'file_path' => $path,
            'original_name' => 'overview.png',
            'extension' => 'png',
            'mime_type' => 'image/png',
            'file_size' => 15,
        ]);
    }

    public function test_only_administrators_may_open_the_recycle_bin(): void
    {
        $this->actingAs($this->architect())->get(route('admin.recycle-bin.index'))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.recycle-bin.index'))->assertOk();
    }

    public function test_non_administrators_cannot_restore_or_purge(): void
    {
        $diagram = $this->makeDiagram();
        $diagram->delete();

        $architect = $this->architect();
        $this->actingAs($architect)->post(route('admin.recycle-bin.diagrams.restore', $diagram->id))->assertForbidden();
        $this->actingAs($architect)->delete(route('admin.recycle-bin.diagrams.purge', $diagram->id))->assertForbidden();

        $this->assertSoftDeleted($diagram);
    }

    public function test_an_administrator_can_restore_a_diagram(): void
    {
        $diagram = $this->makeDiagram();
        $diagram->delete();

        $this->actingAs($this->admin())
            ->post(route('admin.recycle-bin.diagrams.restore', $diagram->id))
            ->assertRedirect();

        $this->assertNotSoftDeleted($diagram->fresh());
    }

    public function test_restoring_an_already_restored_diagram_is_handled_gracefully(): void
    {
        $diagram = $this->makeDiagram();
        $diagram->delete();
        $diagram->restore();

        $this->actingAs($this->admin())
            ->post(route('admin.recycle-bin.diagrams.restore', $diagram->id))
            ->assertRedirect()
            ->assertSessionHas('status', 'That diagram is no longer in the recycle bin.');
    }

    public function test_a_diagram_whose_file_vanished_still_restores_with_a_warning(): void
    {
        $diagram = $this->makeDiagram();
        $diagram->delete();
        Storage::disk('local')->delete($diagram->file_path);

        $response = $this->actingAs($this->admin())
            ->post(route('admin.recycle-bin.diagrams.restore', $diagram->id));

        $this->assertNotSoftDeleted($diagram->fresh());
        $this->assertStringContainsString('file is missing', session('status'));
        $response->assertRedirect();
    }

    public function test_a_diagram_cannot_be_restored_while_its_project_is_deleted(): void
    {
        $diagram = $this->makeDiagram();
        $this->project->delete();
        $diagram->delete();

        $this->actingAs($this->admin())
            ->post(route('admin.recycle-bin.diagrams.restore', $diagram->id))
            ->assertRedirect();

        $this->assertSoftDeleted($diagram->fresh());
        $this->assertStringContainsString('Restore the parent project first', session('status'));
    }

    public function test_restoring_a_project_brings_back_the_diagrams_deleted_with_it(): void
    {
        $kept = $this->makeDiagram('Deleted earlier on purpose');
        $kept->delete();
        $this->travel(2)->hours();

        $withProject = $this->makeDiagram('Deleted with the project');
        $withProject->delete();
        $this->project->delete();

        $this->actingAs($this->admin())
            ->post(route('admin.recycle-bin.projects.restore', $this->project->id))
            ->assertRedirect();

        $this->assertNotSoftDeleted($this->project->fresh());
        $this->assertNotSoftDeleted($withProject->fresh());

        // A diagram deleted separately, hours earlier, stays deleted.
        $this->assertSoftDeleted($kept->fresh());
    }

    public function test_a_project_is_not_restored_when_its_code_has_been_reused(): void
    {
        $this->project->delete();

        Project::create([
            'client_id' => $this->project->client_id,
            'project_type_id' => $this->project->project_type_id,
            'name' => 'Replacement',
            'code' => 'AH-NWT-001',
            'environment' => 'production',
            'status' => 'active',
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.recycle-bin.projects.restore', $this->project->id))
            ->assertRedirect();

        $this->assertSoftDeleted($this->project->fresh());
        $this->assertStringContainsString('is in use', session('status'));
    }

    public function test_purging_a_diagram_removes_the_row_and_the_file(): void
    {
        $diagram = $this->makeDiagram();
        $path = $diagram->file_path;
        $diagram->delete();

        $this->actingAs($this->admin())
            ->delete(route('admin.recycle-bin.diagrams.purge', $diagram->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('diagrams', ['id' => $diagram->id]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_purging_a_project_removes_its_diagrams_and_files(): void
    {
        $diagram = $this->makeDiagram();
        $path = $diagram->file_path;
        $this->project->delete();

        $this->actingAs($this->admin())
            ->delete(route('admin.recycle-bin.projects.purge', $this->project->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('projects', ['id' => $this->project->id]);
        $this->assertDatabaseMissing('diagrams', ['id' => $diagram->id]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_the_prune_command_only_purges_past_the_retention_window(): void
    {
        config(['archhub.uploads.recycle_bin_days' => 30]);

        $recent = $this->makeDiagram('Recent');
        $recent->delete();

        $old = $this->makeDiagram('Old');
        $old->delete();
        $old->forceFill(['deleted_at' => now()->subDays(45)])->saveQuietly();

        $this->artisan('diagrams:prune')->assertSuccessful();

        $this->assertDatabaseMissing('diagrams', ['id' => $old->id]);
        $this->assertSoftDeleted($recent->fresh());
        Storage::disk('local')->assertMissing($old->file_path);
        Storage::disk('local')->assertExists($recent->file_path);
    }

    public function test_prune_dry_run_deletes_nothing(): void
    {
        $old = $this->makeDiagram('Old');
        $old->delete();
        $old->forceFill(['deleted_at' => now()->subDays(45)])->saveQuietly();

        $this->artisan('diagrams:prune --dry-run')->assertSuccessful();

        $this->assertSoftDeleted($old->fresh());
        Storage::disk('local')->assertExists($old->file_path);
    }
}
