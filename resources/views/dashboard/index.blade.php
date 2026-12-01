@extends('layouts.app')
@section('title', 'Home')

@php
    // Build the conic-gradient stops for the "Projects by Type" donut.
    $total = max($stats['projects'], 1);
    $cursor = 0;
    $slices = [];
    foreach ($byType as $type) {
        $start = $cursor;
        $cursor += $type->projects_count / $total * 100;
        $slices[] = $type->hex().' '.round($start, 2).'% '.round($cursor, 2).'%';
    }
    $gradient = $slices ? 'conic-gradient('.implode(',', $slices).')' : 'conic-gradient(#e6e8ef 0 100%)';
@endphp

@section('content')
    <div class="page-head" data-dashboard-home>
        <div>
            <h1 class="page-title">{{ now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening') }}, {{ str(auth()->user()->name)->after(' ')->toString() ?: auth()->user()->name }}</h1>
            <p class="page-sub">Here's what's happening across your client architecture portfolio.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('projects.index', [], false) }}" class="btn btn-ghost">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V17"/></svg>
                Export report
            </a>
            <a href="{{ route('diagrams.index', [], false) }}" class="btn btn-primary">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M4 18v1.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V18"/></svg>
                Upload diagram
            </a>
        </div>
    </div>

    {{-- KPIs --}}
    <div class="grid g12 kpi-row" style="margin-bottom:16px">
        <div class="card kpi span3">
            <div class="kpi-top">
                <div class="kpi-ico" style="background:#eef2ff;color:#4f46e5">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7.5A1.5 1.5 0 0 1 4.5 6h4l2 2.5h9A1.5 1.5 0 0 1 21 10v8.5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5z"/></svg>
                </div>
                <span class="kpi-label">Total Projects</span>
            </div>
            <div class="kpi-val">{{ $stats['projects'] }}</div>
            <div class="kpi-foot"><span class="trend up">▲ {{ $stats['projects_this_quarter'] }}</span> added this quarter</div>
            <svg class="spark" width="110" height="40" viewBox="0 0 110 40" fill="none"><path d="M0 32 15 28 30 30 45 20 60 23 75 13 90 16 110 6" stroke="#4f46e5" stroke-width="2" stroke-linecap="round"/><path d="M0 32 15 28 30 30 45 20 60 23 75 13 90 16 110 6V40H0z" fill="url(#sp1)"/><defs><linearGradient id="sp1" x1="0" y1="0" x2="0" y2="40"><stop stop-color="#4f46e5" stop-opacity=".22"/><stop offset="1" stop-color="#4f46e5" stop-opacity="0"/></linearGradient></defs></svg>
        </div>

        <div class="card kpi span3">
            <div class="kpi-top">
                <div class="kpi-ico" style="background:#e8f6fe;color:#0284c7">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="7" rx="1.6"/><rect x="3" y="13" width="18" height="7" rx="1.6"/><path d="M7 7.5h.01M7 16.5h.01"/></svg>
                </div>
                <span class="kpi-label">Registered Services</span>
            </div>
            <div class="kpi-val">{{ $stats['services'] }}</div>
            <div class="kpi-foot">{{ $stats['avg_services'] }} average per project</div>
            <svg class="spark" width="110" height="40" viewBox="0 0 110 40" fill="none"><path d="M0 30 15 26 30 27 45 18 60 21 75 12 90 14 110 8" stroke="#0ea5e9" stroke-width="2" stroke-linecap="round"/><path d="M0 30 15 26 30 27 45 18 60 21 75 12 90 14 110 8V40H0z" fill="url(#sp2)"/><defs><linearGradient id="sp2" x1="0" y1="0" x2="0" y2="40"><stop stop-color="#0ea5e9" stop-opacity=".22"/><stop offset="1" stop-color="#0ea5e9" stop-opacity="0"/></linearGradient></defs></svg>
        </div>

        <div class="card kpi span3">
            <div class="kpi-top">
                <div class="kpi-ico" style="background:#e7f8f1;color:#059669">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="6" r="2.6"/><circle cx="18" cy="6" r="2.6"/><circle cx="12" cy="18" r="2.6"/><path d="M8.3 7.4 10.6 15.9M15.7 7.4 13.4 15.9M8.6 6h6.8"/></svg>
                </div>
                <span class="kpi-label">Service Connections</span>
            </div>
            <div class="kpi-val">{{ $stats['connections'] }}</div>
            <div class="kpi-foot">
                @if ($stats['failing_connections'])
                    <span class="pill p-rose" style="height:19px">{{ $stats['failing_connections'] }} failing</span> health checks
                @else
                    <span class="pill p-emerald" style="height:19px">All healthy</span>
                @endif
            </div>
            <svg class="spark" width="110" height="40" viewBox="0 0 110 40" fill="none"><path d="M0 24 15 27 30 20 45 22 60 15 75 18 90 10 110 12" stroke="#10b981" stroke-width="2" stroke-linecap="round"/><path d="M0 24 15 27 30 20 45 22 60 15 75 18 90 10 110 12V40H0z" fill="url(#sp3)"/><defs><linearGradient id="sp3" x1="0" y1="0" x2="0" y2="40"><stop stop-color="#10b981" stop-opacity=".22"/><stop offset="1" stop-color="#10b981" stop-opacity="0"/></linearGradient></defs></svg>
        </div>

        <div class="card kpi span3">
            <div class="kpi-top">
                <div class="kpi-ico" style="background:#f3f0ff;color:#7c3aed">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="6" rx="1.4"/><rect x="14" y="3" width="7" height="6" rx="1.4"/><rect x="8.5" y="15" width="7" height="6" rx="1.4"/><path d="M6.5 9v2.5a1.5 1.5 0 0 0 1.5 1.5h8a1.5 1.5 0 0 0 1.5-1.5V9"/></svg>
                </div>
                <span class="kpi-label">Architecture Diagrams</span>
            </div>
            <div class="kpi-val">{{ $stats['diagrams'] }}</div>
            <div class="kpi-foot"><span class="trend up">▲ {{ $stats['diagrams_this_week'] }}</span> uploaded this week</div>
            <svg class="spark" width="110" height="40" viewBox="0 0 110 40" fill="none"><path d="M0 28 15 24 30 26 45 17 60 19 75 11 90 13 110 5" stroke="#8b5cf6" stroke-width="2" stroke-linecap="round"/><path d="M0 28 15 24 30 26 45 17 60 19 75 11 90 13 110 5V40H0z" fill="url(#sp4)"/><defs><linearGradient id="sp4" x1="0" y1="0" x2="0" y2="40"><stop stop-color="#8b5cf6" stop-opacity=".22"/><stop offset="1" stop-color="#8b5cf6" stop-opacity="0"/></linearGradient></defs></svg>
        </div>
    </div>

    {{-- Charts --}}
    <div class="grid g12" style="margin-bottom:22px">
        <div class="card span5" data-dashboard-chart>
            <div class="card-head">
                <div>
                    <div class="card-title">Projects by Type</div>
                    <div class="card-sub">Distribution across {{ $stats['projects'] }} client projects</div>
                </div>
            </div>
            <div class="card-body">
                <div class="donut-wrap">
                    <div style="position:relative;width:168px;height:168px">
                        <div class="donut" data-dashboard-donut style="background:{{ $gradient }}"></div>
                        <div class="donut-center">
                            <div style="font-size:26px;font-weight:700;letter-spacing:-1px">{{ $stats['projects'] }}</div>
                            <div style="font-size:11.5px;color:var(--muted)">Projects</div>
                        </div>
                    </div>
                    <div class="legend">
                        @forelse ($byType as $type)
                            <a href="{{ route('projects.index', ['type' => $type->id], false) }}" class="legend-row">
                                <span class="swatch" style="background:{{ $type->hex() }}"></span>
                                <span class="legend-name">{{ $type->name }}</span>
                                <span class="legend-val">{{ $type->projects_count }}</span>
                                <span class="legend-pct">{{ round($type->projects_count / $total * 100) }}%</span>
                            </a>
                        @empty
                            <p class="card-sub">No projects yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="card span4" data-dashboard-chart>
            <div class="card-head">
                <div><div class="card-title">Projects by Status</div><div class="card-sub">Current lifecycle stage</div></div>
            </div>
            <div class="card-body">
                <div class="bars">
                    @foreach ($byStatus as $row)
                        @php
                            $gradientBar = match ($row['key']) {
                                'active' => 'linear-gradient(90deg,#34d399,#10b981)',
                                'in_review' => 'linear-gradient(90deg,#fbbf24,#f59e0b)',
                                'planning' => 'linear-gradient(90deg,#60a5fa,#3b82f6)',
                                default => 'linear-gradient(90deg,#cbd5e1,#94a3b8)',
                            };
                        @endphp
                        <div class="bar-row">
                            <div class="bar-top"><span class="bar-name">{{ $row['label'] }}</span><span class="bar-num">{{ $row['count'] }}</span></div>
                            <div class="track"><div class="fill" style="width:{{ round($row['count'] / $maxStatus * 100) }}%;background:{{ $gradientBar }}"></div></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card span3">
            <div class="card-head">
                <div><div class="card-title">Connection Health</div><div class="card-sub">Top monitored links</div></div>
            </div>
            <div class="card-body" style="padding-top:14px">
                @forelse ($connectionHealth as $connection)
                    <div class="conn">
                        <span class="status-dot {{ $connection->statusDot() }}"></span>
                        <div style="min-width:0">
                            <div class="conn-name">{{ $connection->source?->name }} → {{ $connection->target?->name }}</div>
                            <div class="conn-path">{{ strtoupper($connection->protocol) }} · {{ $connection->latencyLabel() }}</div>
                        </div>
                    </div>
                @empty
                    <p class="card-sub">No connections registered.</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Recently viewed --}}
    <div style="display:flex;align-items:center;margin-bottom:13px">
        <div>
            <div style="font-size:15.5px;font-weight:620;letter-spacing:-.2px">Recently Viewed</div>
            <div style="font-size:12.5px;color:var(--muted);margin-top:2px">Your last 3 opened projects</div>
        </div>
        <a href="{{ route('projects.index', [], false) }}" class="btn btn-ghost btn-sm spacer">View all projects</a>
    </div>

    <div class="rv-grid" style="margin-bottom:22px">
        @forelse ($recentlyViewed as $view)
            @php
                $project = $view->project;
                $preview = $project->diagrams->first();
            @endphp
            <a href="{{ route('projects.show', $project, false) }}" class="rv-card">
                <div class="rv-thumb">
                    @if ($preview && $preview->isInlineViewable())
                        <img src="{{ route('diagrams.file', $preview, false) }}" alt="{{ $preview->title }}">
                    @else
                        @include('partials.file-glyph', ['extension' => $preview?->formatLabel() ?? 'NONE'])
                    @endif
                    <span class="rv-time">{{ $view->viewed_at->diffForHumans(short: true) }}</span>
                </div>
                <div class="rv-body">
                    <div class="rv-name">{{ $project->name }}</div>
                    <div class="rv-client">{{ $project->client->name }}</div>
                    <div class="rv-meta">
                        <span class="pill" style="background:{{ $project->type->hex() }}1a;color:{{ $project->type->hex() }}">
                            <span class="pill-dot" style="background:currentColor"></span>{{ $project->type->name }}
                        </span>
                        <span style="font-size:11.5px;color:var(--muted)">
                            {{ $project->services()->count() }} services · {{ $project->connections()->count() }} connections
                        </span>
                    </div>
                </div>
            </a>
        @empty
            <div class="card" style="grid-column:1/-1">
                <div class="empty">
                    <div class="empty-ico">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3 2"/></svg>
                    </div>
                    <div style="font-weight:600">Nothing viewed yet</div>
                    <div style="font-size:13px;color:var(--muted);margin:4px 0 16px">Open a project and it will appear here.</div>
                    <a href="{{ route('projects.index', [], false) }}" class="btn btn-primary" style="display:inline-flex">Browse projects</a>
                </div>
            </div>
        @endforelse
    </div>

    {{-- Activity + environments --}}
    <div class="grid g12">
        <div class="card span7">
            <div class="card-head">
                <div><div class="card-title">Recent Activity</div></div>
                <div class="right"><a href="{{ route('admin.index', ['tab' => 'audit'], false) }}" class="btn btn-ghost btn-sm">View audit log</a></div>
            </div>
            <div class="card-body">
                <div class="feed">
                    @forelse ($activity as $entry)
                        @php
                            $tones = [
                                'violet' => ['#f3f0ff', '#7c3aed'],
                                'emerald' => ['#e7f8f1', '#059669'],
                                'rose' => ['#fff0f3', '#e11d48'],
                                'sky' => ['#e8f6fe', '#0284c7'],
                            ];
                            [$bg, $fg] = $tones[$entry->tone()];
                        @endphp
                        <div class="feed-item">
                            <div class="feed-ico" style="background:{{ $bg }};color:{{ $fg }}">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M4 18v1.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V18"/></svg>
                            </div>
                            <div>
                                <div class="feed-txt">
                                    <b>{{ $entry->user?->name ?? 'System' }}</b>
                                    {!! str(e($entry->description))->replaceMatches('/\*\*(.+?)\*\*/', '<b>$1</b>') !!}
                                </div>
                                <div class="feed-time">{{ $entry->created_at->diffForHumans() }}</div>
                            </div>
                        </div>
                    @empty
                        <p class="card-sub">No activity recorded yet.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="card span5" data-dashboard-chart>
            <div class="card-head">
                <div><div class="card-title">Projects by Environment</div><div class="card-sub">Deployment footprint</div></div>
            </div>
            <div class="card-body">
                <div class="bars">
                    @foreach ($byEnvironment as $row)
                        @php
                            $gradientBar = match ($row['key']) {
                                'production' => 'linear-gradient(90deg,#818cf8,#4f46e5)',
                                'staging' => 'linear-gradient(90deg,#38bdf8,#0ea5e9)',
                                default => 'linear-gradient(90deg,#a78bfa,#8b5cf6)',
                            };
                        @endphp
                        <div class="bar-row">
                            <div class="bar-top"><span class="bar-name">{{ $row['label'] }}</span><span class="bar-num">{{ $row['count'] }}</span></div>
                            <div class="track"><div class="fill" style="width:{{ round($row['count'] / $maxEnvironment * 100) }}%;background:{{ $gradientBar }}"></div></div>
                        </div>
                    @endforeach
                </div>
                <div style="margin-top:20px;padding-top:16px;border-top:1px solid #f0f2f6;display:flex;gap:10px">
                    <div style="flex:1;background:var(--surface-2);border:1px solid var(--border);border-radius:10px;padding:12px">
                        <div style="font-size:11.5px;color:var(--muted)">Avg. services / project</div>
                        <div style="font-size:19px;font-weight:680;margin-top:3px">{{ $stats['avg_services'] }}</div>
                    </div>
                    <div style="flex:1;background:var(--surface-2);border:1px solid var(--border);border-radius:10px;padding:12px">
                        <div style="font-size:11.5px;color:var(--muted)">Diagram coverage</div>
                        <div style="font-size:19px;font-weight:680;margin-top:3px">{{ $stats['diagram_coverage'] }}%</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
