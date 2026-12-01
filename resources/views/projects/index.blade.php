@extends('layouts.app')
@section('title', 'Projects')

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">Projects</h1>
            <p class="page-sub">Client project architectures and their registered service connections.</p>
        </div>
        <div class="page-head-actions">
            <button class="btn btn-ghost" onclick="toast('CSV export is queued for a later milestone')">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V17"/></svg>
                Export CSV
            </button>
        </div>
    </div>

    <form class="toolbar" method="GET" action="{{ route('projects.index', [], false) }}" data-filter-form>
        <div class="field">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/></svg>
            <input type="search" name="search" placeholder="Search by project or client…" value="{{ $filters['search'] ?? '' }}">
        </div>

        <select class="select" name="type">
            <option value="">All types</option>
            @foreach ($types as $type)
                <option value="{{ $type->id }}" @selected(($filters['type'] ?? null) == $type->id)>{{ $type->name }}</option>
            @endforeach
        </select>

        <select class="select" name="status">
            <option value="">All statuses</option>
            @foreach (\App\Models\Project::STATUSES as $status)
                <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ Str::of($status)->replace('_', ' ')->title() }}</option>
            @endforeach
        </select>

        <select class="select" name="environment">
            <option value="">All environments</option>
            @foreach ($environments as $environment)
                <option value="{{ $environment->code }}" @selected(($filters['environment'] ?? null) === $environment->code)>{{ $environment->name }}</option>
            @endforeach
        </select>

        <span class="count-note spacer">Showing {{ $projects->count() }} of {{ $totalProjects }} projects</span>
    </form>

    <div class="card" style="overflow:hidden">
        <table class="tbl">
            <thead>
                <tr>
                    <th style="width:30%">Project</th>
                    <th>Type</th>
                    <th>Environment</th>
                    <th style="text-align:right">Services</th>
                    <th style="text-align:right">Connections</th>
                    <th style="text-align:right">Diagrams</th>
                    <th>Status</th>
                    <th>Last updated</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($projects as $project)
                    <tr>
                        <td>
                            <div class="cell-main">
                                <div class="proj-ico" style="background:{{ $project->type->gradient() }}">{{ $project->initials() }}</div>
                                <div>
                                    <div class="cell-name">{{ $project->name }}</div>
                                    <div class="cell-sub">{{ $project->client->name }} · {{ $project->code }}</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="pill" style="background:{{ $project->type->hex() }}1a;color:{{ $project->type->hex() }}">{{ $project->type->name }}</span>
                        </td>
                        <td style="color:var(--text-2)">{{ $project->environmentLabel() }}</td>
                        <td style="text-align:right" class="num">{{ $project->services_count }}</td>
                        <td style="text-align:right" class="num">{{ $project->connections_count }}</td>
                        <td style="text-align:right" class="num">{{ $project->diagrams_count }}</td>
                        <td>
                            <span class="pill {{ $project->statusPill() }}">
                                <span class="pill-dot" style="background:currentColor"></span>{{ $project->statusLabel() }}
                            </span>
                        </td>
                        <td style="color:var(--muted);font-size:12.5px">{{ $project->updated_at->diffForHumans() }}</td>
                        <td>
                            <div class="row-actions">
                                <a class="mini-btn" title="View architecture" href="{{ route('projects.show', $project, false) }}">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.8-6.5 10-6.5S22 12 22 12s-3.8 6.5-10 6.5S2 12 2 12"/><circle cx="12" cy="12" r="2.8"/></svg>
                                </a>
                                <a class="mini-btn" title="Diagrams" href="{{ route('diagrams.index', ['project' => $project->id], false) }}">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="6" rx="1.4"/><rect x="14" y="3" width="7" height="6" rx="1.4"/><rect x="8.5" y="15" width="7" height="6" rx="1.4"/><path d="M6.5 9v2.5a1.5 1.5 0 0 0 1.5 1.5h8a1.5 1.5 0 0 0 1.5-1.5V9"/></svg>
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9">
                            <div class="empty">
                                <div class="empty-ico">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/></svg>
                                </div>
                                <div style="font-weight:600">No projects match your filters</div>
                                <div style="font-size:13px;color:var(--muted);margin-top:4px">Try a different search term or clear the filters.</div>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="pager">{{ $projects->links('partials.pagination') }}</div>
@endsection
