@extends('layouts.app')
@section('title', 'Settings')

@php
    $tabs = ['general' => 'General', 'uploads' => 'Diagram Uploads'];
    if (auth()->user()->isAdministrator()) {
        $tabs['storage'] = 'Storage';
    }
    $tabs += ['notifications' => 'Notifications', 'auth' => 'Authentication'];
    $maxMb = round(config('ayilarc.uploads.max_size_kb') / 1024);
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">Settings</h1>
            <p class="page-sub">Application preferences, upload policy and integrations.</p>
        </div>
    </div>

    <div class="tabs">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('settings.index', ['tab' => $key], false) }}" class="tab {{ $tab === $key ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>

    @if ($tab === 'storage' && auth()->user()->isAdministrator())
        <div class="card">
            <div class="card-head">
                <div>
                    <div class="card-title">Diagram storage location</div>
                    <div class="card-sub">Private files are streamed through authenticated application routes.</div>
                </div>
            </div>
            <div class="card-body">
                @if ($errors->has('storage_path'))
                    <div class="alert alert-err" style="margin-bottom:16px">{{ $errors->first('storage_path') }}</div>
                @endif

                <form method="POST" action="{{ route('settings.storage.update', [], false) }}" id="diagram-storage-form">
                    @csrf
                    <div class="fg">
                        <label class="lbl" for="storage_path">Absolute server path</label>
                        <input class="inp @error('storage_path') err @enderror" id="storage_path" name="storage_path"
                               value="{{ old('storage_path', $storagePath) }}" placeholder="/home/data/ayilarc" required>
                        <span class="hint">The web server must be able to read and write this directory. Saving a new path copies existing diagram files and keeps their relative paths.</span>
                        @error('storage_path') <span class="err-msg">{{ $message }}</span> @enderror
                    </div>
                    <div style="margin-top:18px">
                        <button class="btn btn-primary" type="submit">Save storage path</button>
                    </div>
                </form>
            </div>
        </div>
    @else
    <div class="grid g12">
        <div class="card span7">
            <div class="card-head"><div><div class="card-title">Organisation</div><div class="card-sub">Shown across the application</div></div></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="fg"><label class="lbl">Organisation name</label><input class="inp" value="{{ config('ayilarc.organisation') }}"></div>
                    <div class="fg"><label class="lbl">Default client code prefix</label><input class="inp" value="{{ config('ayilarc.client_code_prefix') }}"></div>
                    <div class="fg"><label class="lbl">Timezone</label>
                        <select class="select" style="height:38px"><option>{{ config('app.timezone') }}</option><option>Asia/Kolkata</option><option>Europe/London</option></select>
                    </div>
                    <div class="fg"><label class="lbl">Date format</label>
                        <select class="select" style="height:38px"><option>DD MMM YYYY</option><option>YYYY-MM-DD</option><option>MM/DD/YYYY</option></select>
                    </div>
                    <div class="fg full">
                        <label class="lbl">Internal portal URL</label>
                        <input class="inp" value="{{ config('ayilarc.portal_url') }}">
                        <span class="hint">Used in email notifications sent on the internal network.</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="card span5">
            <div class="card-head"><div><div class="card-title">Diagram Upload Policy</div><div class="card-sub">Applies to all projects</div></div></div>
            <div class="card-body" style="padding-top:6px">
                <div class="srow">
                    <div class="srow-txt"><div class="srow-name">Allowed file types</div>
                        <div class="srow-sub">{{ strtoupper(implode(', ', config('ayilarc.uploads.allowed_extensions'))) }}</div></div>
                </div>
                <div class="srow">
                    <div class="srow-txt"><div class="srow-name">Maximum file size</div><div class="srow-sub">{{ $maxMb }} MB per diagram</div></div>
                </div>
                <div class="srow">
                    <div class="srow-txt"><div class="srow-name">Keep version history</div><div class="srow-sub">Retain previous revisions on re-upload</div></div>
                    <div class="switch {{ config('ayilarc.uploads.keep_versions') ? 'on' : '' }}" data-switch></div>
                </div>
                <div class="srow">
                    <div class="srow-txt"><div class="srow-name">Require approval before publish</div><div class="srow-sub">Architect sign-off for new diagrams</div></div>
                    <div class="switch {{ config('ayilarc.uploads.require_approval') ? 'on' : '' }}" data-switch></div>
                </div>
                <div class="srow">
                    <div class="srow-txt"><div class="srow-name">Soft delete (recycle bin)</div>
                        <div class="srow-sub">Deleted diagrams recoverable for {{ config('ayilarc.uploads.recycle_bin_days') }} days</div></div>
                    <div class="switch on" data-switch></div>
                </div>
                <div class="srow">
                    <div class="srow-txt"><div class="srow-name">Storage disk</div>
                        <div class="srow-sub">Private disk — files stream through an authenticated route</div></div>
                    <span class="pill p-slate">{{ config('ayilarc.uploads.disk') }}</span>
                </div>
            </div>
        </div>
    </div>
    @endif
@endsection
