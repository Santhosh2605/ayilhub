<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function makeProject(string $name, string $code, ProjectType $type, Client $client): Project
    {
        return Project::create([
            'client_id' => $client->id,
            'project_type_id' => $type->id,
            'name' => $name,
            'code' => $code,
            'environment' => 'production',
            'status' => 'active',
        ]);
    }

    public function test_the_dashboard_shows_counts_and_the_type_breakdown(): void
    {
        $type = ProjectType::create(['name' => 'Client Portal', 'slug' => 'client-portal', 'color' => 'violet']);
        $client = Client::create(['name' => 'Northwind Trading', 'code' => 'AH-NWT']);
        $this->makeProject('Portal A', 'A-1', $type, $client);
        $this->makeProject('Portal B', 'B-1', $type, $client);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Total Projects')
            ->assertSee('Client Portal')
            ->assertSee('conic-gradient', false);
    }

    public function test_recently_viewed_lists_the_last_three_projects_for_this_user(): void
    {
        $type = ProjectType::create(['name' => 'Client Portal', 'slug' => 'client-portal', 'color' => 'violet']);
        $client = Client::create(['name' => 'Northwind Trading', 'code' => 'AH-NWT']);
        $user = User::factory()->create();

        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta'] as $index => $name) {
            $project = $this->makeProject($name, "CODE-{$index}", $type, $client);
            $this->actingAs($user)->get(route('projects.show', $project))->assertOk();
        }

        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();

        // Most recent three only, oldest ("Alpha") dropped.
        $response->assertSee('Delta')->assertSee('Charlie')->assertSee('Bravo');
        $this->assertSame(3, substr_count($response->getContent(), 'class="rv-name"'));
    }

    public function test_viewing_a_project_is_recorded_once_per_user_and_bumps_the_count(): void
    {
        $type = ProjectType::create(['name' => 'Client Portal', 'slug' => 'client-portal', 'color' => 'violet']);
        $client = Client::create(['name' => 'Northwind Trading', 'code' => 'AH-NWT']);
        $project = $this->makeProject('Alpha', 'A-1', $type, $client);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('projects.show', $project));
        $this->actingAs($user)->get(route('projects.show', $project));

        $this->assertDatabaseCount('project_views', 1);
        $this->assertSame(2, $project->views()->sole()->view_count);
    }

    public function test_another_users_history_does_not_leak(): void
    {
        $type = ProjectType::create(['name' => 'Client Portal', 'slug' => 'client-portal', 'color' => 'violet']);
        $client = Client::create(['name' => 'Northwind Trading', 'code' => 'AH-NWT']);
        $project = $this->makeProject('Secret Project', 'S-1', $type, $client);

        $this->actingAs(User::factory()->create())->get(route('projects.show', $project));

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Nothing viewed yet');
    }
}
