<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Diagram;
use App\Models\Environment;
use App\Models\Project;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EnvironmentController extends Controller
{
    public function create(): View
    {
        return $this->form(new Environment, false);
    }

    public function store(Request $request): RedirectResponse
    {
        $name = Str::upper(trim((string) $request->input('name')));
        $request->merge(['name' => $name, 'code' => Str::slug($name)]);
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');

        $environment = Environment::create($data);
        ActivityLog::record('admin.environment.created', 'created environment **'.$environment->name.'**', $environment);

        return $this->toList('Environment created.');
    }

    public function edit(Environment $environment): View
    {
        return $this->form($environment, true);
    }

    public function update(Request $request, Environment $environment): RedirectResponse
    {
        $request->merge([
            'name' => Str::upper(trim((string) $request->input('name'))),
            'code' => $environment->code,
        ]);
        $data = $this->validated($request, $environment);
        unset($data['code']);
        $data['is_active'] = $request->boolean('is_active');

        $environment->update($data);
        ActivityLog::record('admin.environment.updated', 'updated environment **'.$environment->name.'**', $environment);

        return $this->toList('Environment updated.');
    }

    public function destroy(Environment $environment): RedirectResponse
    {
        $isInUse = Project::withTrashed()->where('environment', $environment->code)->exists()
            || Service::where('environment', $environment->code)->exists()
            || Diagram::withTrashed()->where('environment', $environment->code)->exists();

        if ($isInUse) {
            return $this->toList(errors: ['environment' => 'This environment is assigned to existing records. Deactivate it instead of deleting it.']);
        }

        ActivityLog::record('admin.environment.deleted', 'deleted environment **'.$environment->name.'**', $environment);
        $environment->delete();

        return $this->toList('Environment deleted.');
    }

    private function validated(Request $request, ?Environment $environment = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:32', Rule::unique('environments', 'name')->ignore($environment?->id)],
            'code' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('environments', 'code')->ignore($environment?->id)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function form(Environment $environment, bool $editing): View
    {
        return view('admin.form', [
            'resource' => 'environments',
            'resourceLabel' => 'Environment',
            'record' => $environment,
            'editing' => $editing,
            'heading' => $editing ? 'Edit environment' : 'Create environment',
            'indexUrl' => route('admin.index', ['tab' => 'environments'], false),
            'storeUrl' => route('admin.environments.store', [], false),
            'updateUrl' => $editing ? route('admin.environments.update', $environment, false) : null,
        ]);
    }

    private function toList(?string $message = null, array $errors = []): RedirectResponse
    {
        $redirect = redirect()->route('admin.index', ['tab' => 'environments']);
        if ($message) {
            $redirect->with('status', $message);
        }
        if ($errors) {
            $redirect->withErrors($errors);
        }

        return $redirect;
    }
}
