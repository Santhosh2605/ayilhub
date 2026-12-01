@extends('layouts.app')
@section('title', 'Backups')

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">Backups</h1>
            <p class="page-sub">Full archives: PostgreSQL dump, diagram files and a signed manifest.</p>
        </div>
        <div class="page-head-actions">
            <form method="POST" action="{{ route('admin.backups.store', [], false) }}">
                @csrf
                <button class="btn btn-primary" @disabled($running)>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V17"/></svg>
                    {{ $running ? 'Backup in progress…' : 'Create backup' }}
                </button>
            </form>
        </div>
    </div>

    @include('admin.backup-tabs')

    @if ($running)
        <div class="card" style="margin-bottom:16px;border-color:#bfdbfe;background:#f5fbff">
            <div class="card-body" style="display:flex;align-items:center;gap:12px;padding:14px 18px">
                <span class="status-dot warn"></span>
                <div style="font-size:13.5px">
                    A backup is running in the background. It is processed by the queue worker, not this page —
                    reload in a moment to see the result.
                </div>
                <a href="{{ route('admin.index', ['tab' => 'backup-management', 'section' => 'backups'], false) }}" class="btn btn-ghost btn-sm spacer">Refresh</a>
            </div>
        </div>
    @endif

    <div class="grid g12 kpi-row" style="margin-bottom:16px">
        <div class="card kpi span3">
            <div class="kpi-label">Archives stored</div>
            <div class="kpi-val" style="font-size:24px;margin:8px 0 0">{{ $diskUsage['count'] }}</div>
        </div>
        <div class="card kpi span3">
            <div class="kpi-label">Space used</div>
            <div class="kpi-val" style="font-size:24px;margin:8px 0 0">
                {{ $diskUsage['used'] >= 1048576 ? round($diskUsage['used'] / 1048576, 1).' MB' : round($diskUsage['used'] / 1024).' KB' }}
            </div>
        </div>
        <div class="card kpi span3">
            <div class="kpi-label">Retention</div>
            <div class="kpi-val" style="font-size:19px;margin:8px 0 0">{{ $retention['daily'] }} daily · {{ $retention['weekly'] }} weekly</div>
        </div>
        <div class="card kpi span3">
            <div class="kpi-label">Verified archives</div>
            <div class="kpi-val" style="font-size:24px;margin:8px 0 0">
                {{ \App\Models\Backup::where('verification_status', 'verified')->count() }}
            </div>
        </div>
    </div>

    <div class="card" style="overflow:hidden">
        <div class="card-head">
            <div>
                <div class="card-title">Archive history</div>
                <div class="card-sub">Nightly at 01:30 · verified by test restore at 03:00 · pruned at 04:00</div>
            </div>
        </div>

        <table class="tbl">
            <thead>
                <tr>
                    <th style="width:24%">Archive</th>
                    <th>Contents</th>
                    <th>Size</th>
                    <th>Checksum</th>
                    <th>Status</th>
                    <th>Verification</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($backups as $backup)
                    <tr>
                        <td>
                            <div class="cell-name">{{ $backup->filename ?? '—' }}</div>
                            <div class="cell-sub">
                                {{ $backup->created_at->format('d M Y H:i') }} ·
                                {{ ucfirst($backup->trigger) }} · {{ ucfirst($backup->tier) }}
                                @if ($backup->duration()) · {{ $backup->duration() }} @endif
                            </div>
                        </td>
                        <td style="font-size:12.5px;color:var(--text-2)">
                            @if ($backup->manifest)
                                {{ $backup->manifest['counts']['projects'] ?? 0 }} projects ·
                                {{ $backup->manifest['counts']['diagrams'] ?? 0 }} diagrams<br>
                                <span class="cell-sub">{{ $backup->manifest['diagram_files'] ?? 0 }} files</span>
                            @else
                                <span style="color:var(--muted)">—</span>
                            @endif
                        </td>
                        <td class="num" style="color:var(--text-2)">{{ $backup->size ? $backup->humanSize() : '—' }}</td>
                        <td>
                            @if ($backup->checksum)
                                <span class="conn-path" title="{{ $backup->checksum }}">{{ substr($backup->checksum, 0, 12) }}…</span>
                            @else
                                <span style="color:var(--muted)">—</span>
                            @endif
                        </td>
                        <td>
                            <span class="pill {{ $backup->statusPill() }}">
                                <span class="pill-dot" style="background:currentColor"></span>{{ ucfirst($backup->status) }}
                            </span>
                            @if ($backup->error)
                                <div class="cell-sub" style="color:#be123c;max-width:220px">{{ Str::limit($backup->error, 90) }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="pill {{ $backup->verificationPill() }}">{{ ucfirst($backup->verification_status) }}</span>
                            @if ($backup->verified_at)
                                <div class="cell-sub">{{ $backup->verified_at->diffForHumans() }}</div>
                            @endif
                        </td>
                        <td>
                            <div class="row-actions">
                                @if ($backup->isCompleted() && $backup->exists())
                                    <a class="mini-btn" title="Download" href="{{ route('admin.backups.download', $backup, false) }}">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V17"/></svg>
                                    </a>
                                    <a class="mini-btn" title="Validate for recovery" href="{{ route('admin.backups.validate', $backup, false) }}">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4 6.2v5.1c0 4.6 3.3 8.5 8 9.7 4.7-1.2 8-5.1 8-9.7V6.2z"/><path d="m9.3 12 1.9 1.9 3.6-3.8"/></svg>
                                    </a>
                                @endif
                                <form method="POST" action="{{ route('admin.backups.destroy', $backup, false) }}"
                                      onsubmit="return confirm('Permanently delete this archive? This cannot be undone.')">
                                    @csrf @method('DELETE')
                                    <button class="mini-btn danger" title="Delete archive">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16"/><path d="M9.5 7V5.5A1.5 1.5 0 0 1 11 4h2a1.5 1.5 0 0 1 1.5 1.5V7"/><path d="M6.5 7l.8 12.1A1.5 1.5 0 0 0 8.8 20.5h6.4a1.5 1.5 0 0 0 1.5-1.4L17.5 7"/></svg>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="empty">
                                <div class="empty-ico">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="6" rx="1.6"/><path d="M5 10v9a1.5 1.5 0 0 0 1.5 1.5h11A1.5 1.5 0 0 0 19 19v-9"/><path d="M10 14h4"/></svg>
                                </div>
                                <div style="font-weight:600">No backups yet</div>
                                <div style="font-size:13px;color:var(--muted);margin-top:4px">
                                    Create one now, or wait for the nightly scheduled run.
                                </div>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="pager">{{ $backups->links('partials.pagination') }}</div>

    <div class="card" style="margin-top:20px">
        <div class="card-head"><div><div class="card-title">Recovery</div></div></div>
        <div class="card-body" style="font-size:13.5px;color:var(--text-2);line-height:1.65">
            <p>
                Restoring is a command-line operation, by design. A web request cannot safely replace the
                database it is running on, and a restore needs privileges the application's database account
                deliberately does not have.
            </p>
            <p style="margin-top:10px">
                Use <b>Validate for recovery</b> on an archive to authenticate it and get the exact command
                to run. The restore builds a new database, checks it, and only then switches over — keeping
                the previous database and files for rollback.
            </p>
        </div>
    </div>
@endsection
