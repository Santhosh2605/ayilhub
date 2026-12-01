<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Diagram;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DiagramTest extends TestCase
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

    private function architect(): User
    {
        return User::factory()->create(['role' => 'architect', 'is_active' => true]);
    }

    private function viewer(): User
    {
        return User::factory()->create(['role' => 'viewer', 'is_active' => true]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'project_id' => $this->project->id,
            'title' => 'Solution Overview',
            'diagram_type' => 'solution',
            'version' => 'v1.0',
            'environment' => 'production',
            'file' => UploadedFile::fake()->image('overview.png', 900, 600),
        ], $overrides);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $diagram = Diagram::create([
            'project_id' => $this->project->id,
            'title' => 'Private',
            'file_path' => 'diagrams/1/x.png',
            'original_name' => 'x.png',
            'extension' => 'png',
            'mime_type' => 'image/png',
        ]);

        $this->get(route('diagrams.index'))->assertRedirect(route('login'));
        $this->get(route('diagrams.file', $diagram))->assertRedirect(route('login'));
        $this->get(route('diagrams.download', $diagram))->assertRedirect(route('login'));
    }

    public function test_an_architect_can_upload_a_diagram(): void
    {
        $response = $this->actingAs($this->architect())->post(route('diagrams.store'), $this->payload());

        $response->assertRedirect(route('diagrams.index'));

        $diagram = Diagram::sole();
        $this->assertSame('Solution Overview', $diagram->title);
        $this->assertSame('png', $diagram->extension);
        $this->assertTrue($diagram->is_current);
        Storage::disk('local')->assertExists($diagram->file_path);
    }

    public function test_uploaded_files_are_stored_outside_the_public_directory(): void
    {
        $this->actingAs($this->architect())->post(route('diagrams.store'), $this->payload());

        $this->assertStringStartsWith('diagrams/', Diagram::sole()->file_path);
        $this->assertFalse(str_contains(Diagram::sole()->file_path, 'public'));
    }

    public function test_disallowed_file_types_are_rejected(): void
    {
        $response = $this->actingAs($this->architect())->post(route('diagrams.store'), $this->payload([
            'file' => UploadedFile::fake()->create('payload.exe', 20),
        ]));

        $response->assertSessionHasErrors('file');
        $this->assertSame(0, Diagram::count());
    }

    public function test_oversized_files_are_rejected(): void
    {
        config(['ayilarc.uploads.max_size_kb' => 100]);

        $response = $this->actingAs($this->architect())->post(route('diagrams.store'), $this->payload([
            'file' => UploadedFile::fake()->create('huge.png', 500),
        ]));

        $response->assertSessionHasErrors('file');
    }

    public function test_re_uploading_the_same_title_supersedes_the_previous_revision(): void
    {
        $user = $this->architect();

        $this->actingAs($user)->post(route('diagrams.store'), $this->payload(['version' => 'v1.0']));
        $this->actingAs($user)->post(route('diagrams.store'), $this->payload(['version' => 'v2.0']));

        $this->assertSame(2, Diagram::count());
        $this->assertFalse(Diagram::where('version', 'v1.0')->sole()->is_current);
        $this->assertTrue(Diagram::where('version', 'v2.0')->sole()->is_current);
    }

    public function test_a_viewer_cannot_upload_or_delete(): void
    {
        $this->actingAs($this->architect())->post(route('diagrams.store'), $this->payload());
        $diagram = Diagram::sole();

        $this->actingAs($this->viewer())->post(route('diagrams.store'), $this->payload())->assertForbidden();
        $this->actingAs($this->viewer())->delete(route('diagrams.destroy', $diagram))->assertForbidden();

        $this->assertNotSoftDeleted($diagram);
    }

    public function test_deleting_soft_deletes_and_keeps_the_file_for_restore(): void
    {
        $user = $this->architect();
        $this->actingAs($user)->post(route('diagrams.store'), $this->payload());
        $diagram = Diagram::sole();

        $this->actingAs($user)->delete(route('diagrams.destroy', $diagram))->assertRedirect();

        $this->assertSoftDeleted($diagram);
        Storage::disk('local')->assertExists($diagram->file_path);
        $this->assertSame(0, Diagram::count());

        $this->actingAs($user)->post(route('diagrams.restore', $diagram->id))->assertRedirect();
        $this->assertSame(1, Diagram::count());
    }

    public function test_the_index_filters_by_project_type_and_search(): void
    {
        $user = $this->architect();
        // followingRedirects() consumes the "uploaded successfully" flash, which
        // would otherwise still be on the page during the assertions below.
        $this->actingAs($user)->followingRedirects()
            ->post(route('diagrams.store'), $this->payload(['title' => 'Core Topology', 'diagram_type' => 'network']));
        $this->actingAs($user)->followingRedirects()
            ->post(route('diagrams.store'), $this->payload(['title' => 'Settlement Routing', 'diagram_type' => 'integration']));

        $this->actingAs($user)->get(route('diagrams.index', ['type' => 'network']))
            ->assertSee('Core Topology')->assertDontSee('Settlement Routing');

        $this->actingAs($user)->get(route('diagrams.index', ['search' => 'settlement']))
            ->assertSee('Settlement Routing')->assertDontSee('Core Topology');
    }

    public function test_both_grid_and_list_views_render(): void
    {
        $user = $this->architect();
        $this->actingAs($user)->post(route('diagrams.store'), $this->payload());

        $this->actingAs($user)->get(route('diagrams.index', ['view' => 'grid']))->assertOk()->assertSee('dcard', false);
        $this->actingAs($user)->get(route('diagrams.index', ['view' => 'list']))->assertOk()->assertSee('dl-thumb', false);
    }

    public function test_the_stored_file_streams_to_authenticated_users(): void
    {
        $user = $this->architect();
        $this->actingAs($user)->post(route('diagrams.store'), $this->payload());
        $diagram = Diagram::sole();

        $this->actingAs($user)->get(route('diagrams.file', $diagram))->assertOk();
        $this->actingAs($this->viewer())->get(route('diagrams.download', $diagram))->assertOk();
    }
}
