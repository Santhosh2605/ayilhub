<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function create(): View
    {
        return $this->form(new Client, false);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');

        $client = Client::create($data);
        ActivityLog::record('admin.client.created', 'created client **'.Str::limit($client->name, 120).'**', $client);

        return $this->toList('Client created.');
    }

    public function edit(Client $client): View
    {
        return $this->form($client, true);
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $this->validated($request, $client);
        $data['is_active'] = $request->boolean('is_active');

        $client->update($data);
        ActivityLog::record('admin.client.updated', 'updated client **'.Str::limit($client->name, 120).'**', $client);

        return $this->toList('Client updated.');
    }

    public function destroy(Client $client): RedirectResponse
    {
        if (Project::withTrashed()->where('client_id', $client->id)->exists()) {
            return $this->toList(errors: ['client' => 'This client has projects. Deactivate it instead of deleting it.']);
        }

        ActivityLog::record('admin.client.deleted', 'deleted client **'.Str::limit($client->name, 120).'**', $client);
        $client->delete();

        return $this->toList('Client deleted.');
    }

    private function validated(Request $request, ?Client $client = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:32', Rule::unique('clients', 'code')->ignore($client?->id)],
            'industry' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function form(Client $client, bool $editing): View
    {
        return view('admin.form', [
            'resource' => 'clients',
            'resourceLabel' => 'Client',
            'record' => $client,
            'editing' => $editing,
            'heading' => $editing ? 'Edit client' : 'Create client',
            'indexUrl' => route('admin.index', ['tab' => 'clients'], false),
            'storeUrl' => route('admin.clients.store', [], false),
            'updateUrl' => $editing ? route('admin.clients.update', $client, false) : null,
        ]);
    }

    private function toList(?string $message = null, array $errors = []): RedirectResponse
    {
        $redirect = redirect()->route('admin.index', ['tab' => 'clients']);
        if ($message) {
            $redirect->with('status', $message);
        }
        if ($errors) {
            $redirect->withErrors($errors);
        }

        return $redirect;
    }
}
