<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectType;
use App\Models\ProjectView;
use App\Models\Environment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->only(['search', 'type', 'status', 'environment']);

        $projects = Project::query()
            ->with(['client', 'type', 'owner', 'environmentDefinition'])
            ->withCount(['services', 'connections', 'diagrams'])
            ->filter($filters)
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();

        return view('projects.index', [
            'projects' => $projects,
            'types' => ProjectType::orderBy('sort_order')->get(),
            'environments' => Environment::orderBy('sort_order')->get(),
            'filters' => $filters,
            'totalProjects' => Project::count(),
        ]);
    }

    public function show(Project $project): View
    {
        $this->rememberView($project);

        $project->load([
            'client', 'type', 'owner', 'environmentDefinition',
            'services' => fn ($q) => $q->orderBy('name'),
            'connections.source', 'connections.target',
            'diagrams' => fn ($q) => $q->with('uploader')->latest(),
        ]);

        return view('projects.show', ['project' => $project]);
    }

    /** Upsert the per-user view record that powers "Recently Viewed" on the dashboard. */
    private function rememberView(Project $project): void
    {
        $view = ProjectView::firstOrNew([
            'user_id' => Auth::id(),
            'project_id' => $project->id,
        ]);

        $view->view_count = ($view->exists ? $view->view_count : 0) + 1;
        $view->viewed_at = now();
        $view->save();
    }
}
