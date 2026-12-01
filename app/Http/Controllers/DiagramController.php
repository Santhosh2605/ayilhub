<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDiagramRequest;
use App\Models\ActivityLog;
use App\Models\Diagram;
use App\Models\Environment;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiagramController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->only(['search', 'project', 'type']);
        $view = $request->query('view') === 'list' ? 'list' : 'grid';

        $diagrams = Diagram::query()
            ->with(['project.client', 'uploader'])
            ->filter($filters)
            ->latest()
            ->paginate($view === 'list' ? 25 : 12)
            ->withQueryString();

        return view('diagrams.index', [
            'diagrams' => $diagrams,
            'projects' => Project::orderBy('name')->get(['id', 'name']),
            'environments' => Environment::where('is_active', true)->orderBy('sort_order')->get(),
            'filters' => $filters,
            'view' => $view,
        ]);
    }

    public function store(StoreDiagramRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $file = $request->file('file');
        $project = Project::findOrFail($data['project_id']);

        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs(
            "diagrams/{$project->id}",
            Str::uuid().'.'.$extension,
            config('archhub.uploads.disk')
        );

        // Supersede any previous revision carrying the same title in this project.
        if (config('archhub.uploads.keep_versions')) {
            Diagram::where('project_id', $project->id)
                ->where('title', $data['title'])
                ->update(['is_current' => false]);
        }

        $diagram = Diagram::create([
            ...$data,
            'uploaded_by' => Auth::id(),
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'extension' => $extension,
            'mime_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize(),
            'checksum' => hash_file('sha256', $file->getRealPath()),
            'is_current' => true,
        ]);

        ActivityLog::record(
            'diagram.uploaded',
            "uploaded **{$diagram->title} {$diagram->version}** to **{$project->name}**",
            $diagram,
        );

        return redirect()
            ->route('diagrams.index')
            ->with('status', "\"{$diagram->title}\" uploaded successfully");
    }

    /** Streams the stored file for inline viewing in the lightbox. */
    public function file(Diagram $diagram): StreamedResponse
    {
        $disk = Storage::disk(config('archhub.uploads.disk'));

        abort_unless($disk->exists($diagram->file_path), 404);

        return $disk->response($diagram->file_path, $diagram->original_name, [
            'Content-Type' => $diagram->mime_type,
            // SVGs are rendered in an <img>, which blocks scripts inside them.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(Diagram $diagram): StreamedResponse
    {
        $disk = Storage::disk(config('archhub.uploads.disk'));

        abort_unless($disk->exists($diagram->file_path), 404);

        return $disk->download($diagram->file_path, $diagram->original_name);
    }

    public function destroy(Diagram $diagram): RedirectResponse
    {
        abort_unless(Auth::user()->canManageDiagrams(), 403);

        $title = $diagram->title;

        // Soft delete keeps the file on disk so the recycle bin can restore it.
        $diagram->delete();

        ActivityLog::record(
            'diagram.deleted',
            "moved **{$title}** to the recycle bin",
            $diagram,
        );

        return back()->with('status', "\"{$title}\" moved to recycle bin");
    }

    public function restore(int $diagram): RedirectResponse
    {
        abort_unless(Auth::user()->canManageDiagrams(), 403);

        $trashed = Diagram::onlyTrashed()->findOrFail($diagram);
        $trashed->restore();

        ActivityLog::record('diagram.restored', "restored **{$trashed->title}**", $trashed);

        return back()->with('status', "\"{$trashed->title}\" restored");
    }
}
