@extends('layouts.app')
@section('title', 'Diagrams')

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">Diagrams</h1>
            <p class="page-sub">Upload, browse and manage project architecture diagrams.</p>
        </div>
        @can('manage-diagrams')
            <div class="page-head-actions">
                <button class="btn btn-primary" data-open-modal="uploadModal">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M4 18v1.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V18"/></svg>
                    Upload diagram
                </button>
            </div>
        @endcan
    </div>

    <form class="toolbar" method="GET" action="{{ route('diagrams.index', [], false) }}" data-filter-form>
        <input type="hidden" name="view" value="{{ $view }}">

        <div class="field">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/></svg>
            <input type="search" name="search" placeholder="Search diagrams…" value="{{ $filters['search'] ?? '' }}">
        </div>

        <select class="select" name="project">
            <option value="">All projects</option>
            @foreach ($projects as $project)
                <option value="{{ $project->id }}" @selected(($filters['project'] ?? null) == $project->id)>{{ $project->name }}</option>
            @endforeach
        </select>

        <select class="select" name="type">
            <option value="">All diagram types</option>
            @foreach (\App\Models\Diagram::TYPES as $key => $label)
                <option value="{{ $key }}" @selected(($filters['type'] ?? null) === $key)>{{ $label }}</option>
            @endforeach
        </select>

        <div class="spacer" style="display:flex;align-items:center;gap:10px">
            <span class="count-note">{{ $diagrams->total() }} {{ Str::plural('diagram', $diagrams->total()) }}</span>
            <div class="seg">
                <a href="{{ route('diagrams.index', array_merge(request()->except('page'), ['view' => 'grid']), false) }}"
                   class="{{ $view === 'grid' ? 'active' : '' }}" title="Grid view">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7.5" height="7.5" rx="1.6"/><rect x="13.5" y="3" width="7.5" height="7.5" rx="1.6"/><rect x="3" y="13.5" width="7.5" height="7.5" rx="1.6"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.6"/></svg>
                </a>
                <a href="{{ route('diagrams.index', array_merge(request()->except('page'), ['view' => 'list']), false) }}"
                   class="{{ $view === 'list' ? 'active' : '' }}" title="List view">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6h13M8 12h13M8 18h13"/><path d="M3.5 6h.01M3.5 12h.01M3.5 18h.01"/></svg>
                </a>
            </div>
        </div>
    </form>

    @if ($diagrams->isEmpty())
        <div class="card">
            <div class="empty">
                <div class="empty-ico">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="6" rx="1.4"/><rect x="14" y="3" width="7" height="6" rx="1.4"/><rect x="8.5" y="15" width="7" height="6" rx="1.4"/><path d="M6.5 9v2.5a1.5 1.5 0 0 0 1.5 1.5h8a1.5 1.5 0 0 0 1.5-1.5V9"/></svg>
                </div>
                <div style="font-weight:600">No diagrams found</div>
                <div style="font-size:13px;color:var(--muted);margin:4px 0 16px">
                    {{ array_filter($filters) ? 'Try a different search term or clear the filters.' : 'Upload an architecture diagram to get started.' }}
                </div>
                @can('manage-diagrams')
                    <button class="btn btn-primary" style="display:inline-flex" data-open-modal="uploadModal">Upload diagram</button>
                @endcan
            </div>
        </div>
    @elseif ($view === 'grid')
        @include('diagrams.partials.grid')
    @else
        @include('diagrams.partials.list')
    @endif

    <div class="pager">{{ $diagrams->links('partials.pagination') }}</div>

    {{-- Lightbox payload, read by app.js --}}
    @php
        $canDelete = auth()->user()->canManageDiagrams();
        $payload = $diagrams->getCollection()->map(fn ($diagram) => [
            'id' => $diagram->id,
            'title' => $diagram->title,
            'project' => $diagram->project->name,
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
    @can('manage-diagrams')
        @include('diagrams.partials.upload-modal')
    @endcan
@endpush
