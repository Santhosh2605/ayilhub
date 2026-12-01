<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Environment;
use App\Models\Project;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServiceController extends Controller
{
    public function create(): View
    {
        return $this->form(new Service, false);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['is_external'] = $request->boolean('is_external');
        $data['is_active'] = $request->boolean('is_active');

        $service = Service::create($data);
        ActivityLog::record('admin.service.created', 'created service **'.Str::limit($service->name, 120).'**', $service);

        return $this->toList('Service created.');
    }

    public function edit(Service $service): View
    {
        return $this->form($service, true);
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $data = $this->validated($request, $service);
        $data['is_external'] = $request->boolean('is_external');
        $data['is_active'] = $request->boolean('is_active');

        if ((int) $data['project_id'] !== $service->project_id
            && ($service->incomingConnections()->exists() || $service->outgoingConnections()->exists())) {
            return back()->withInput()->withErrors(['project_id' => 'Remove this service’s connections before moving it to another project.']);
        }

        $service->update($data);
        ActivityLog::record('admin.service.updated', 'updated service **'.Str::limit($service->name, 120).'**', $service);

        return $this->toList('Service updated.');
    }

    public function destroy(Service $service): RedirectResponse
    {
        if ($service->incomingConnections()->exists() || $service->outgoingConnections()->exists()) {
            return $this->toList(errors: ['service' => 'This service has connections. Remove those connections before deleting it.']);
        }

        ActivityLog::record('admin.service.deleted', 'deleted service **'.Str::limit($service->name, 120).'**', $service);
        $service->delete();

        return $this->toList('Service deleted.');
    }

    private function validated(Request $request, ?Service $service = null): array
    {
        return $request->validate([
            'project_id' => ['required', Rule::exists('projects', 'id')->where(fn ($query) => $query->whereNull('deleted_at'))],
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(Service::KINDS)],
            'hostname' => ['nullable', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'environment' => ['required', Rule::exists('environments', 'code')->where(function ($query) use ($service) {
                $query->where('is_active', true);
                if ($service) {
                    $query->orWhere('code', $service->environment);
                }
            })],
            'owner_team' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'is_external' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function form(Service $service, bool $editing): View
    {
        return view('admin.form', [
            'resource' => 'services',
            'resourceLabel' => 'Service',
            'record' => $service,
            'editing' => $editing,
            'heading' => $editing ? 'Edit service' : 'Create service',
            'indexUrl' => route('admin.index', ['tab' => 'services'], false),
            'storeUrl' => route('admin.services.store', [], false),
            'updateUrl' => $editing ? route('admin.services.update', $service, false) : null,
            'projects' => Project::with('client')->orderBy('name')->get(),
            'kinds' => Service::KINDS,
            'environments' => Environment::query()
                ->where('is_active', true)
                ->when($editing, fn ($query) => $query->orWhere('code', $service->environment))
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    private function toList(?string $message = null, array $errors = []): RedirectResponse
    {
        $redirect = redirect()->route('admin.index', ['tab' => 'services']);
        if ($message) {
            $redirect->with('status', $message);
        }
        if ($errors) {
            $redirect->withErrors($errors);
        }

        return $redirect;
    }
}
