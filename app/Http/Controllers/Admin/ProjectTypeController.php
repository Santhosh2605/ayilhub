<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\ProjectType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectTypeController extends Controller
{
    private const COLORS = ['violet', 'sky', 'emerald', 'amber', 'slate'];

    public function create(): View
    {
        return $this->form(new ProjectType, false);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['slug' => Str::slug((string) $request->input('slug'))]);
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');

        $type = ProjectType::create($data);
        ActivityLog::record('admin.project_type.created', 'created project type **'.Str::limit($type->name, 120).'**', $type);

        return $this->toList('Project type created.');
    }

    public function edit(ProjectType $projectType): View
    {
        return $this->form($projectType, true);
    }

    public function update(Request $request, ProjectType $projectType): RedirectResponse
    {
        $request->merge(['slug' => Str::slug((string) $request->input('slug'))]);
        $data = $this->validated($request, $projectType);
        $data['is_active'] = $request->boolean('is_active');

        $projectType->update($data);
        ActivityLog::record('admin.project_type.updated', 'updated project type **'.Str::limit($projectType->name, 120).'**', $projectType);

        return $this->toList('Project type updated.');
    }

    public function destroy(ProjectType $projectType): RedirectResponse
    {
        if (Project::withTrashed()->where('project_type_id', $projectType->id)->exists()) {
            return $this->toList(errors: ['project_type' => 'This type is assigned to projects. Deactivate it instead of deleting it.']);
        }

        ActivityLog::record('admin.project_type.deleted', 'deleted project type **'.Str::limit($projectType->name, 120).'**', $projectType);
        $projectType->delete();

        return $this->toList('Project type deleted.');
    }

    private function validated(Request $request, ?ProjectType $projectType = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('project_types', 'slug')->ignore($projectType?->id)],
            'color' => ['required', Rule::in(self::COLORS)],
            'description' => ['nullable', 'string', 'max:10000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function form(ProjectType $projectType, bool $editing): View
    {
        return view('admin.form', [
            'resource' => 'project-types',
            'resourceLabel' => 'Project type',
            'record' => $projectType,
            'editing' => $editing,
            'heading' => $editing ? 'Edit project type' : 'Create project type',
            'indexUrl' => route('admin.index', ['tab' => 'types'], false),
            'storeUrl' => route('admin.project-types.store', [], false),
            'updateUrl' => $editing ? route('admin.project-types.update', $projectType, false) : null,
            'colors' => self::COLORS,
        ]);
    }

    private function toList(?string $message = null, array $errors = []): RedirectResponse
    {
        $redirect = redirect()->route('admin.index', ['tab' => 'types']);
        if ($message) {
            $redirect->with('status', $message);
        }
        if ($errors) {
            $redirect->withErrors($errors);
        }

        return $redirect;
    }
}
