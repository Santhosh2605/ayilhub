<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Backup;
use App\Models\Client;
use App\Models\Diagram;
use App\Models\Environment;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(Request $request): View
    {
        $requestedTab = $request->query('tab');
        $tab = in_array($requestedTab, ['users', 'clients', 'types', 'environments', 'services', 'audit', 'backup-management'], true)
            ? $requestedTab
            : (in_array($requestedTab, ['bin', 'backups'], true) ? 'backup-management' : 'users');

        if ($tab === 'backup-management') {
            $section = match (true) {
                $requestedTab === 'bin' => 'bin',
                $requestedTab === 'backups' => 'backups',
                $request->query('section') === 'bin' => 'bin',
                default => 'backups',
            };

            if ($section === 'backups') {
                $completed = Backup::where('status', Backup::STATUS_COMPLETED);

                return view('admin.backups.index', [
                    'tab' => $tab,
                    'section' => $section,
                    'backups' => Backup::with('requester')->latest()->paginate(15),
                    'running' => Backup::hasActiveRun(),
                    'retention' => config('archhub.backup.retention'),
                    'diskUsage' => [
                        'used' => (int) $completed->sum('size'),
                        'count' => (int) $completed->count(),
                    ],
                ]);
            }

            $bin = $request->query('bin') === 'projects' ? 'projects' : 'diagrams';
            $diagrams = Diagram::onlyTrashed()
                ->with(['project' => fn ($query) => $query->withTrashed()])
                ->latest('deleted_at');
            $projects = Project::onlyTrashed()
                ->with(['client', 'type'])
                ->withCount(['diagrams' => fn ($query) => $query->withTrashed()])
                ->latest('deleted_at');

            return view('admin.recycle-bin.index', [
                'tab' => $tab,
                'section' => $section,
                'bin' => $bin,
                'retentionDays' => (int) config('archhub.uploads.recycle_bin_days'),
                'diagrams' => $bin === 'diagrams' ? $diagrams->paginate(15) : null,
                'projects' => $bin === 'projects' ? $projects->paginate(15) : null,
                'diagramCount' => Diagram::onlyTrashed()->count(),
                'projectCount' => Project::onlyTrashed()->count(),
                'storageHeld' => (int) Diagram::onlyTrashed()->sum('file_size'),
            ]);
        }

        return view('admin.index', [
            'tab' => $tab,
            'counts' => [
                'users' => User::where('is_active', true)->count(),
                'inactive' => User::where('is_active', false)->count(),
                'roles' => count(User::ROLES),
                'clients' => Client::count(),
            ],
            'users' => $tab === 'users'
                ? User::withCount('ownedProjects')->orderBy('name')->paginate(15)
                : null,
            'clients' => $tab === 'clients'
                ? Client::withCount('projects')->orderBy('name')->paginate(15)
                : null,
            'types' => $tab === 'types'
                ? ProjectType::withCount('projects')->orderBy('sort_order')->get()
                : null,
            'environments' => $tab === 'environments'
                ? Environment::withCount(['projects' => fn ($query) => $query->withTrashed()])->orderBy('sort_order')->get()
                : null,
            'services' => $tab === 'services'
                ? Service::with(['project.client', 'environmentDefinition'])->orderBy('name')->paginate(20)
                : null,
            'audit' => $tab === 'audit'
                ? ActivityLog::with('user')->latest()->paginate(25)
                : null,
        ]);
    }
}
