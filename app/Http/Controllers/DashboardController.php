<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Diagram;
use App\Models\Environment;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\ProjectView;
use App\Models\Service;
use App\Models\ServiceConnection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $totalProjects = Project::count();

        $byType = ProjectType::query()
            ->withCount('projects')
            ->orderByDesc('projects_count')
            ->get()
            ->filter(fn (ProjectType $type) => $type->projects_count > 0)
            ->values();

        $byStatus = collect(Project::STATUSES)
            ->map(fn (string $status) => [
                'key' => $status,
                'label' => str($status)->replace('_', ' ')->title()->toString(),
                'count' => Project::where('status', $status)->count(),
            ])
            ->filter(fn (array $row) => $row['count'] > 0)
            ->values();

        $byEnvironment = Environment::query()
            ->withCount('projects')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Environment $environment) => [
                'key' => $environment->code,
                'label' => $environment->name,
                'count' => $environment->projects_count,
            ])
            ->filter(fn (array $row) => $row['count'] > 0)
            ->values();

        return view('dashboard.index', [
            'stats' => [
                'projects' => $totalProjects,
                'projects_this_quarter' => Project::where('created_at', '>=', now()->firstOfQuarter())->count(),
                'services' => Service::count(),
                'connections' => ServiceConnection::count(),
                'failing_connections' => ServiceConnection::where('status', 'down')->count(),
                'diagrams' => Diagram::count(),
                'diagrams_this_week' => Diagram::where('created_at', '>=', now()->subWeek())->count(),
                'avg_services' => $totalProjects > 0 ? round(Service::count() / $totalProjects, 1) : 0,
                'diagram_coverage' => $totalProjects > 0
                    ? round(Project::has('diagrams')->count() / $totalProjects * 100)
                    : 0,
            ],
            'byType' => $byType,
            'byStatus' => $byStatus,
            'byEnvironment' => $byEnvironment,
            'maxStatus' => $byStatus->max('count') ?: 1,
            'maxEnvironment' => $byEnvironment->max('count') ?: 1,
            'recentlyViewed' => $this->recentlyViewed(),
            'connectionHealth' => ServiceConnection::with(['source', 'target'])
                ->orderByRaw("CASE status WHEN 'down' THEN 0 WHEN 'degraded' THEN 1 ELSE 2 END")
                ->orderByDesc('last_checked_at')
                ->limit(5)
                ->get(),
            'activity' => ActivityLog::with('user')->latest()->limit(5)->get(),
        ]);
    }

    /** The three projects this user opened most recently. */
    private function recentlyViewed()
    {
        return ProjectView::query()
            ->with(['project.client', 'project.type', 'project.diagrams' => fn ($q) => $q->latest()->limit(1)])
            ->where('user_id', Auth::id())
            ->whereHas('project')
            ->orderByDesc('viewed_at')
            ->limit(3)
            ->get();
    }
}
