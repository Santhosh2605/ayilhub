<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Diagram;
use App\Models\Project;
use App\Services\Backup\BackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class RecycleBinController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->query('bin') === 'projects' ? 'projects' : 'diagrams';
        $retentionDays = (int) config('ayilarc.uploads.recycle_bin_days');

        $diagrams = Diagram::onlyTrashed()
            ->with(['project' => fn ($query) => $query->withTrashed()])
            ->latest('deleted_at');

        $projects = Project::onlyTrashed()
            ->with(['client', 'type'])
            ->withCount(['diagrams' => fn ($query) => $query->withTrashed()])
            ->latest('deleted_at');

        return view('admin.recycle-bin.index', [
            'tab' => 'backup-management',
            'section' => 'bin',
            'bin' => $tab,
            'retentionDays' => $retentionDays,
            'diagrams' => $tab === 'diagrams' ? $diagrams->paginate(15) : null,
            'projects' => $tab === 'projects' ? $projects->paginate(15) : null,
            'diagramCount' => Diagram::onlyTrashed()->count(),
            'projectCount' => Project::onlyTrashed()->count(),
            'storageHeld' => $this->storageHeld(),
        ]);
    }

    public function restoreDiagram(int $id): RedirectResponse
    {
        $diagram = Diagram::onlyTrashed()->find($id);

        if (! $diagram) {
            // Already restored by someone else, or purged.
            return back()->with('status', 'That diagram is no longer in the recycle bin.');
        }

        if ($diagram->project()->withTrashed()->first()?->trashed()) {
            return back()->with('status', 'Restore the parent project first — this diagram belongs to a deleted project.');
        }

        $warning = $this->fileWarning($diagram);
        $diagram->restore();

        ActivityLog::record('diagram.restored', "restored **{$diagram->title}** from the recycle bin", $diagram);

        return back()->with('status', "\"{$diagram->title}\" restored.".$warning);
    }

    /**
     * Restoring a project brings back the diagrams that were deleted with it,
     * so the relationship survives a round trip through the bin.
     */
    public function restoreProject(int $id): RedirectResponse
    {
        $project = Project::onlyTrashed()->find($id);

        if (! $project) {
            return back()->with('status', 'That project is no longer in the recycle bin.');
        }

        // A unique code may have been reused while this one sat in the bin.
        $clash = Project::withTrashed()
            ->where('code', $project->code)
            ->whereNull('deleted_at')
            ->exists();

        if ($clash) {
            return back()->with('status',
                "Cannot restore \"{$project->name}\": project code {$project->code} is in use by an active project. Change that code first.");
        }

        $restoredDiagrams = 0;

        // Captured before the restore: restore() nulls deleted_at, so reading
        // it afterwards would match everything and resurrect diagrams the user
        // had deleted deliberately.
        $window = $project->deleted_at;

        DB::transaction(function () use ($project, $window, &$restoredDiagrams) {
            $project->restore();

            // Only diagrams trashed alongside the project.
            $restoredDiagrams = Diagram::onlyTrashed()
                ->where('project_id', $project->id)
                ->when($window, fn ($q) => $q->whereBetween('deleted_at', [
                    $window->copy()->subMinute(),
                    $window->copy()->addMinute(),
                ]))
                ->restore();
        });

        ActivityLog::record(
            'project.restored',
            "restored project **{$project->name}** with {$restoredDiagrams} diagram(s)",
            $project,
        );

        return back()->with('status', "\"{$project->name}\" restored with {$restoredDiagrams} diagram(s).");
    }

    public function purgeDiagram(int $id): RedirectResponse
    {
        $diagram = Diagram::onlyTrashed()->find($id);

        if (! $diagram) {
            return back()->with('status', 'That diagram has already been removed.');
        }

        // Must not delete files out from under a running backup.
        $lock = Cache::lock(BackupService::LOCK_KEY, 60);

        if (! $lock->get()) {
            return back()->with('status', 'A backup is running. Try again in a few minutes.');
        }

        try {
            $title = $diagram->title;
            Storage::disk(config('ayilarc.uploads.disk'))->delete($diagram->file_path);
            $diagram->forceDelete();

            ActivityLog::record('diagram.purged', "permanently deleted **{$title}**");

            return back()->with('status', "\"{$title}\" permanently deleted.");
        } finally {
            $lock->release();
        }
    }

    public function purgeProject(int $id): RedirectResponse
    {
        $project = Project::onlyTrashed()->find($id);

        if (! $project) {
            return back()->with('status', 'That project has already been removed.');
        }

        $lock = Cache::lock(BackupService::LOCK_KEY, 120);

        if (! $lock->get()) {
            return back()->with('status', 'A backup is running. Try again in a few minutes.');
        }

        try {
            $name = $project->name;
            $disk = Storage::disk(config('ayilarc.uploads.disk'));

            $diagrams = Diagram::withTrashed()->where('project_id', $project->id)->get();

            DB::transaction(function () use ($diagrams, $disk, $project) {
                foreach ($diagrams as $diagram) {
                    $disk->delete($diagram->file_path);
                    $diagram->forceDelete();
                }

                $project->forceDelete();
            });

            ActivityLog::record(
                'project.purged',
                "permanently deleted project **{$name}** and {$diagrams->count()} diagram(s)",
            );

            return back()->with('status', "\"{$name}\" and {$diagrams->count()} diagram(s) permanently deleted.");
        } finally {
            $lock->release();
        }
    }

    private function fileWarning(Diagram $diagram): string
    {
        return Storage::disk(config('ayilarc.uploads.disk'))->exists($diagram->file_path)
            ? ''
            : ' Note: the underlying file is missing from storage, so the record was restored without a preview.';
    }

    private function storageHeld(): int
    {
        return (int) Diagram::onlyTrashed()->sum('file_size');
    }

}
