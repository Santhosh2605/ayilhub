@extends('layouts.app')
@section('title', 'Recycle Bin')

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">Recycle Bin</h1>
            <p class="page-sub">
                Deleted records are recoverable for {{ $retentionDays }} days, then purged automatically.
            </p>
        </div>
    </div>

    @include('admin.backup-tabs')

    <div class="tabs">
        <a href="{{ route('admin.index', ['tab' => 'backup-management', 'section' => 'bin', 'bin' => 'diagrams'], false) }}"
           class="tab {{ $bin === 'diagrams' ? 'active' : '' }}">Diagrams ({{ $diagramCount }})</a>
        <a href="{{ route('admin.index', ['tab' => 'backup-management', 'section' => 'bin', 'bin' => 'projects'], false) }}"
           class="tab {{ $bin === 'projects' ? 'active' : '' }}">Projects ({{ $projectCount }})</a>
    </div>

    @if ($storageHeld > 0)
        <div class="card" style="margin-bottom:16px">
            <div class="card-body" style="padding:13px 18px;font-size:13px;color:var(--text-2)">
                Deleted diagrams are still holding
                <b>{{ $storageHeld >= 1048576 ? round($storageHeld / 1048576, 1).' MB' : round($storageHeld / 1024).' KB' }}</b>
                of storage. Files are retained so a restore is possible; <code>diagrams:prune</code> releases
                them once the {{ $retentionDays }}-day window expires.
            </div>
        </div>
    @endif

    <div class="card" style="overflow:hidden">
        @if ($bin === 'diagrams')
            <table class="tbl">
                <thead>
                    <tr><th style="width:30%">Diagram</th><th>Project</th><th>Deleted</th><th>Purges in</th><th>File</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($diagrams as $diagram)
                        @php
                            $daysLeft = max(0, (int) ($retentionDays - $diagram->deleted_at->diffInDays(now())));
                            $fileExists = Storage::disk(config('ayilarc.uploads.disk'))->exists($diagram->file_path);
                            $parentTrashed = $diagram->project?->trashed();
                        @endphp
                        <tr>
                            <td>
                                <div class="cell-name">{{ $diagram->title }}</div>
                                <div class="cell-sub">{{ $diagram->formatLabel() }} · {{ $diagram->version }} · {{ $diagram->humanSize() }}</div>
                            </td>
                            <td style="color:var(--text-2)">
                                {{ $diagram->project?->name ?? '—' }}
                                @if ($parentTrashed)
                                    <div class="cell-sub" style="color:#b45309">project also deleted</div>
                                @endif
                            </td>
                            <td style="color:var(--muted);font-size:12.5px">{{ $diagram->deleted_at->diffForHumans() }}</td>
                            <td><span class="pill {{ $daysLeft <= 7 ? 'p-rose' : 'p-slate' }}">{{ $daysLeft }} days</span></td>
                            <td>
                                @if ($fileExists)
                                    <span class="pill p-emerald"><span class="pill-dot" style="background:currentColor"></span>present</span>
                                @else
                                    <span class="pill p-amber"><span class="pill-dot" style="background:currentColor"></span>missing</span>
                                @endif
                            </td>
                            <td>
                                <div style="display:flex;gap:7px;justify-content:flex-end">
                                    <form method="POST" action="{{ route('admin.recycle-bin.diagrams.restore', $diagram->id, false) }}">
                                        @csrf
                                        <button class="btn btn-ghost btn-sm" @disabled($parentTrashed)
                                                title="{{ $parentTrashed ? 'Restore the parent project first' : 'Restore this diagram' }}">Restore</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.recycle-bin.diagrams.purge', $diagram->id, false) }}"
                                          onsubmit="return confirm('Permanently delete &quot;{{ addslashes($diagram->title) }}&quot;?\n\nThe file will be erased from storage. This cannot be undone.')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-ghost btn-sm" style="color:#be123c">Delete forever</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6">@include('admin.recycle-bin.empty', ['what' => 'diagrams'])</td></tr>
                    @endforelse
                </tbody>
            </table>
        @else
            <table class="tbl">
                <thead>
                    <tr><th style="width:30%">Project</th><th>Client</th><th>Diagrams</th><th>Deleted</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($projects as $project)
                        <tr>
                            <td>
                                <div class="cell-main">
                                    <div class="proj-ico" style="background:{{ $project->type->gradient() }}">{{ $project->initials() }}</div>
                                    <div>
                                        <div class="cell-name">{{ $project->name }}</div>
                                        <div class="cell-sub">{{ $project->code }}</div>
                                    </div>
                                </div>
                            </td>
                            <td style="color:var(--text-2)">{{ $project->client->name }}</td>
                            <td class="num" style="color:var(--text-2)">{{ $project->diagrams_count }}</td>
                            <td style="color:var(--muted);font-size:12.5px">{{ $project->deleted_at->diffForHumans() }}</td>
                            <td>
                                <div style="display:flex;gap:7px;justify-content:flex-end">
                                    <form method="POST" action="{{ route('admin.recycle-bin.projects.restore', $project->id, false) }}">
                                        @csrf
                                        <button class="btn btn-ghost btn-sm">Restore with diagrams</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.recycle-bin.projects.purge', $project->id, false) }}"
                                          onsubmit="return confirm('Permanently delete &quot;{{ addslashes($project->name) }}&quot; and all {{ $project->diagrams_count }} of its diagrams?\n\nThis cannot be undone.')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-ghost btn-sm" style="color:#be123c">Delete forever</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">@include('admin.recycle-bin.empty', ['what' => 'projects'])</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endif
    </div>

    <div class="pager">
        {{ $bin === 'diagrams' ? $diagrams->links('partials.pagination') : $projects->links('partials.pagination') }}
    </div>
@endsection
