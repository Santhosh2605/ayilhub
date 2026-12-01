@extends('layouts.app')
@section('title', $project->name)

@section('content')
    <div class="page-head">
        <div style="display:flex;align-items:center;gap:14px">
            <div class="proj-ico" style="width:46px;height:46px;border-radius:12px;font-size:15px;background:{{ $project->type->gradient() }}">
                {{ $project->initials() }}
            </div>
            <div>
                <h1 class="page-title">{{ $project->name }}</h1>
                <p class="page-sub">
                    {{ $project->client->name }} · {{ $project->code }} · owned by {{ $project->owner?->name ?? 'Unassigned' }}
                </p>
            </div>
        </div>
        <div class="page-head-actions">
            <span class="pill {{ $project->statusPill() }}" style="height:28px">
                <span class="pill-dot" style="background:currentColor"></span>{{ $project->statusLabel() }}
            </span>
            <a href="{{ route('diagrams.index', ['project' => $project->id], false) }}" class="btn btn-primary">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="6" rx="1.4"/><rect x="14" y="3" width="7" height="6" rx="1.4"/><rect x="8.5" y="15" width="7" height="6" rx="1.4"/><path d="M6.5 9v2.5a1.5 1.5 0 0 0 1.5 1.5h8a1.5 1.5 0 0 0 1.5-1.5V9"/></svg>
                {{ $project->diagrams->count() }} diagrams
            </a>
        </div>
    </div>

    <div class="grid g12 kpi-row" style="margin-bottom:16px">
        <div class="card kpi span3"><div class="kpi-label">Type</div><div style="margin-top:9px"><span class="pill" style="background:{{ $project->type->hex() }}1a;color:{{ $project->type->hex() }}">{{ $project->type->name }}</span></div></div>
        <div class="card kpi span3"><div class="kpi-label">Environment</div><div class="kpi-val" style="font-size:19px;margin:9px 0 0">{{ $project->environmentLabel() }}</div></div>
        <div class="card kpi span3"><div class="kpi-label">Services</div><div class="kpi-val" style="font-size:19px;margin:9px 0 0">{{ $project->services->count() }}</div></div>
        <div class="card kpi span3"><div class="kpi-label">Connections</div><div class="kpi-val" style="font-size:19px;margin:9px 0 0">{{ $project->connections->count() }}</div></div>
    </div>

    @if ($project->description)
        <div class="card" style="margin-bottom:16px">
            <div class="card-body" style="color:var(--text-2);font-size:13.5px">{{ $project->description }}</div>
        </div>
    @endif

    <div class="grid g12" style="margin-bottom:16px">
        <div class="card span5" style="overflow:hidden">
            <div class="card-head"><div><div class="card-title">Services</div><div class="card-sub">Registered components</div></div></div>
            <table class="tbl">
                <thead><tr><th>Service</th><th>Kind</th><th>Endpoint</th></tr></thead>
                <tbody>
                    @forelse ($project->services as $service)
                        <tr>
                            <td>
                                <div class="cell-name">{{ $service->name }}</div>
                                @if ($service->is_external)<div class="cell-sub">External party</div>@endif
                            </td>
                            <td><span class="pill p-slate">{{ ucfirst($service->kind) }}</span></td>
                            <td class="conn-path">{{ $service->endpoint() ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" style="color:var(--muted)">No services registered.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="card span7" style="overflow:hidden">
            <div class="card-head"><div><div class="card-title">Service Connections</div><div class="card-sub">How this architecture is wired together</div></div></div>
            <table class="tbl">
                <thead><tr><th>Source</th><th>Target</th><th>Protocol</th><th>Auth</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($project->connections as $connection)
                        <tr>
                            <td class="cell-name">{{ $connection->source?->name }}</td>
                            <td class="cell-name">{{ $connection->target?->name }}</td>
                            <td><span class="pill p-sky">{{ strtoupper($connection->protocol) }}</span></td>
                            <td style="color:var(--muted);font-size:12.5px">{{ $connection->auth_method ?? '—' }}</td>
                            <td>
                                <div style="display:flex;align-items:center;gap:8px">
                                    <span class="status-dot {{ $connection->statusDot() }}"></span>
                                    <span style="font-size:12.5px;color:var(--text-2)">{{ $connection->latencyLabel() }}</span>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="color:var(--muted)">No connections mapped.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div style="display:flex;align-items:center;margin-bottom:13px">
        <div style="font-size:15.5px;font-weight:620;letter-spacing:-.2px">Architecture Diagrams</div>
        <a href="{{ route('diagrams.index', ['project' => $project->id], false) }}" class="btn btn-ghost btn-sm spacer">Manage diagrams</a>
    </div>

    @if ($project->diagrams->isEmpty())
        <div class="card"><div class="empty">
            <div class="empty-ico">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="6" rx="1.4"/><rect x="14" y="3" width="7" height="6" rx="1.4"/><rect x="8.5" y="15" width="7" height="6" rx="1.4"/><path d="M6.5 9v2.5a1.5 1.5 0 0 0 1.5 1.5h8a1.5 1.5 0 0 0 1.5-1.5V9"/></svg>
            </div>
            <div style="font-weight:600">No diagrams for this project</div>
            <div style="font-size:13px;color:var(--muted);margin:4px 0 16px">Upload one from the Diagrams page.</div>
            <a href="{{ route('diagrams.index', ['project' => $project->id], false) }}" class="btn btn-primary" style="display:inline-flex">Go to Diagrams</a>
        </div></div>
    @else
        <div class="dg">
            @foreach ($project->diagrams as $diagram)
                <a class="dcard" href="{{ route('diagrams.file', $diagram, false) }}" data-open-diagram="{{ $diagram->id }}" aria-label="Open {{ $diagram->title }} in full-screen preview">
                    <div class="dthumb">
                        @if ($diagram->isInlineViewable())
                            <img src="{{ route('diagrams.file', $diagram, false) }}" alt="{{ $diagram->title }}" loading="lazy">
                        @else
                            @include('partials.file-glyph', ['extension' => $diagram->formatLabel()])
                        @endif
                        <span class="dbadge">{{ $diagram->formatLabel() }}</span>
                    </div>
                    <div class="dbody">
                        <div class="dname">{{ $diagram->title }}</div>
                        <div style="margin-top:9px">
                            <span class="pill p-slate">{{ $diagram->typeLabel() }}</span>
                            <span class="pill p-sky">{{ $diagram->version }}</span>
                        </div>
                    </div>
                    <div class="dfoot">
                        <span>{{ $diagram->created_at->format('d M Y') }}</span><span>·</span><span>{{ $diagram->humanSize() }}</span>
                    </div>
                </a>
            @endforeach
        </div>
    @endif

    @php
        $canDelete = auth()->user()->canManageDiagrams();
        $payload = $project->diagrams->map(fn ($diagram) => [
            'id' => $diagram->id,
            'title' => $diagram->title,
            'project' => $project->name,
            'type' => $diagram->typeLabel(),
            'version' => $diagram->version,
            'format' => $diagram->formatLabel(),
            'size' => $diagram->humanSize(),
            'date' => $diagram->created_at->format('d M Y'),
            'uploader' => $diagram->uploader?->name ?? 'Unknown',
            'file' => route('diagrams.file', $diagram, false),
            'download' => route('diagrams.download', $diagram, false),
            'destroy' => route('diagrams.destroy', $diagram, false),
            'inline' => $diagram->isInlineViewable(),
            'pdf' => $diagram->isPdf(),
            'canDelete' => $canDelete,
        ])->values();
    @endphp

    <script type="application/json" id="diagramData">
        {!! json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
    </script>
@endsection

@push('modals')
    @include('diagrams.partials.lightbox')
    @include('diagrams.partials.delete-modal')
@endpush
