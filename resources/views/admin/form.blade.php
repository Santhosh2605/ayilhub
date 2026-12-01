@extends('layouts.app')
@section('title', $heading)

@php
    $value = fn (string $field, mixed $fallback = null) => old($field, data_get($record, $field) ?? $fallback);
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">{{ $heading }}</h1>
            <p class="page-sub">Manage {{ strtolower($resourceLabel) }} records in the administration area.</p>
        </div>
        <a class="btn btn-ghost" href="{{ $indexUrl }}">Back to list</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-err" style="margin-bottom:16px">
            <strong>Please correct the following:</strong>
            <ul style="margin:6px 0 0 18px">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? $updateUrl : $storeUrl }}" class="card">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="card-body">
            <div class="form-grid">
                @if ($resource === 'users')
                    <div class="fg">
                        <label class="lbl" for="name">Name</label>
                        <input class="inp" id="name" name="name" value="{{ $value('name') }}" required>
                        @error('name') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="email">Email</label>
                        <input class="inp" id="email" name="email" type="email" value="{{ $value('email') }}" required>
                        @error('email') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="role">Role</label>
                        <select class="select" id="role" name="role" required>
                            @foreach ($roles as $key => $label)
                                <option value="{{ $key }}" @selected($value('role', 'viewer') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('role') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="job_title">Job title</label>
                        <input class="inp" id="job_title" name="job_title" value="{{ $value('job_title') }}">
                        @error('job_title') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="department">Department</label>
                        <input class="inp" id="department" name="department" value="{{ $value('department') }}">
                        @error('department') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="password">{{ $editing ? 'New password (optional)' : 'Password' }}</label>
                        <input class="inp" id="password" name="password" type="password" autocomplete="new-password" {{ $editing ? '' : 'required' }}>
                        @error('password') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="password_confirmation">Confirm password</label>
                        <input class="inp" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" {{ $editing ? '' : 'required' }}>
                    </div>
                    <div class="fg full">
                        <input type="hidden" name="is_active" value="0">
                        <label class="lbl"><input type="checkbox" name="is_active" value="1" @checked($value('is_active', true))> Active account</label>
                        @error('is_active') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>

                @elseif ($resource === 'clients')
                    <div class="fg">
                        <label class="lbl" for="name">Client name</label>
                        <input class="inp" id="name" name="name" value="{{ $value('name') }}" required>
                        @error('name') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="code">Client code</label>
                        <input class="inp" id="code" name="code" value="{{ $value('code') }}" required>
                        @error('code') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="industry">Industry</label>
                        <input class="inp" id="industry" name="industry" value="{{ $value('industry') }}">
                        @error('industry') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="contact_name">Primary contact</label>
                        <input class="inp" id="contact_name" name="contact_name" value="{{ $value('contact_name') }}">
                        @error('contact_name') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="contact_email">Contact email</label>
                        <input class="inp" id="contact_email" name="contact_email" type="email" value="{{ $value('contact_email') }}">
                        @error('contact_email') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg full">
                        <label class="lbl" for="notes">Notes</label>
                        <textarea class="inp" id="notes" name="notes" rows="4">{{ $value('notes') }}</textarea>
                        @error('notes') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg full">
                        <input type="hidden" name="is_active" value="0">
                        <label class="lbl"><input type="checkbox" name="is_active" value="1" @checked($value('is_active', true))> Active client</label>
                    </div>

                @elseif ($resource === 'project-types')
                    <div class="fg">
                        <label class="lbl" for="name">Type name</label>
                        <input class="inp" id="name" name="name" value="{{ $value('name') }}" required>
                        @error('name') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="slug">Slug</label>
                        <input class="inp" id="slug" name="slug" value="{{ $value('slug') }}" placeholder="api-integration" required>
                        @error('slug') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="color">Colour</label>
                        <select class="select" id="color" name="color" required>
                            @foreach ($colors as $color)
                                <option value="{{ $color }}" @selected($value('color', 'slate') === $color)>{{ ucfirst($color) }}</option>
                            @endforeach
                        </select>
                        @error('color') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="sort_order">Sort order</label>
                        <input class="inp" id="sort_order" name="sort_order" type="number" min="0" max="65535" value="{{ $value('sort_order', 0) }}" required>
                        @error('sort_order') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg full">
                        <label class="lbl" for="description">Description</label>
                        <textarea class="inp" id="description" name="description" rows="4">{{ $value('description') }}</textarea>
                        @error('description') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg full">
                        <input type="hidden" name="is_active" value="0">
                        <label class="lbl"><input type="checkbox" name="is_active" value="1" @checked($value('is_active', true))> Active type</label>
                    </div>

                @elseif ($resource === 'environments')
                    <div class="fg">
                        <label class="lbl" for="name">Environment name</label>
                        <input class="inp" id="name" name="name" value="{{ $value('name') }}" maxlength="32" required>
                        @error('name') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="code">Internal code</label>
                        @if ($editing)
                            <input class="inp" id="code" value="{{ $value('code') }}" readonly>
                            <small class="card-sub">The code stays fixed so existing records remain linked.</small>
                        @else
                            <input class="inp" id="code" value="Generated from the name" readonly>
                            <small class="card-sub">For example, “User Acceptance Test” becomes “user-acceptance-test”.</small>
                        @endif
                        @error('code') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="sort_order">Sort order</label>
                        <input class="inp" id="sort_order" name="sort_order" type="number" min="0" max="65535" value="{{ $value('sort_order', 0) }}" required>
                        @error('sort_order') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <input type="hidden" name="is_active" value="0">
                        <label class="lbl"><input type="checkbox" name="is_active" value="1" @checked($value('is_active', true))> Active environment</label>
                        @error('is_active') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>

                @else
                    <div class="fg full">
                        <label class="lbl" for="project_id">Project</label>
                        <select class="select" id="project_id" name="project_id" required>
                            <option value="">Select a project</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected((string) $value('project_id') === (string) $project->id)>{{ $project->client->name }} — {{ $project->name }}</option>
                            @endforeach
                        </select>
                        @error('project_id') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="name">Service name</label>
                        <input class="inp" id="name" name="name" value="{{ $value('name') }}" required>
                        @error('name') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="kind">Kind</label>
                        <select class="select" id="kind" name="kind" required>
                            @foreach ($kinds as $kind)
                                <option value="{{ $kind }}" @selected($value('kind', 'application') === $kind)>{{ ucfirst($kind) }}</option>
                            @endforeach
                        </select>
                        @error('kind') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="hostname">Hostname</label>
                        <input class="inp" id="hostname" name="hostname" value="{{ $value('hostname') }}">
                        @error('hostname') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="port">Port</label>
                        <input class="inp" id="port" name="port" type="number" min="1" max="65535" value="{{ $value('port') }}">
                        @error('port') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="environment">Environment</label>
                        <select class="select" id="environment" name="environment" required>
                            @foreach ($environments as $environment)
                                <option value="{{ $environment->code }}" @selected($value('environment', 'production') === $environment->code)>{{ $environment->name }}{{ $environment->is_active ? '' : ' (Inactive)' }}</option>
                            @endforeach
                        </select>
                        @error('environment') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <label class="lbl" for="owner_team">Owner team</label>
                        <input class="inp" id="owner_team" name="owner_team" value="{{ $value('owner_team') }}">
                        @error('owner_team') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg full">
                        <label class="lbl" for="description">Description</label>
                        <textarea class="inp" id="description" name="description" rows="4">{{ $value('description') }}</textarea>
                        @error('description') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div class="fg">
                        <input type="hidden" name="is_external" value="0">
                        <label class="lbl"><input type="checkbox" name="is_external" value="1" @checked($value('is_external', false))> External service</label>
                    </div>
                    <div class="fg">
                        <input type="hidden" name="is_active" value="0">
                        <label class="lbl"><input type="checkbox" name="is_active" value="1" @checked($value('is_active', true))> Active service</label>
                    </div>
                @endif
            </div>
        </div>

        <div class="card-foot" style="display:flex;justify-content:flex-end;gap:8px;padding:14px 20px">
            <a class="btn btn-ghost" href="{{ $indexUrl }}">Cancel</a>
            <button class="btn btn-primary" type="submit">{{ $editing ? 'Save changes' : 'Create '.$resourceLabel }}</button>
        </div>
    </form>
@endsection
