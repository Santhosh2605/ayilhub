@extends('layouts.app')
@section('title', 'Validate archive')

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">Recovery validation</h1>
            <p class="page-sub">{{ $backup->filename }} · created {{ $backup->created_at->format('d M Y H:i') }}</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('admin.backups.index', [], false) }}" class="btn btn-ghost">Back to backups</a>
        </div>
    </div>

    @if ($error)
        <div class="card" style="border-color:#fdd3dc;background:#fff5f7">
            <div class="card-body">
                <div style="font-weight:620;color:#be123c">This archive cannot be used for recovery</div>
                <div style="font-size:13.5px;color:#9f1239;margin-top:6px">{{ $error }}</div>
            </div>
        </div>
    @else
        @php $ok = $inspection['validation']['ok']; $manifest = $inspection['manifest']; @endphp

        <div class="card" style="margin-bottom:16px;border-color:{{ $ok ? '#cfeee1' : '#fdd3dc' }};background:{{ $ok ? '#f3fcf8' : '#fff5f7' }}">
            <div class="card-body" style="display:flex;align-items:center;gap:13px">
                <div style="width:40px;height:40px;border-radius:11px;display:grid;place-items:center;flex:none;background:#fff;color:{{ $ok ? '#059669' : '#e11d48' }}">
                    @if ($ok)
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                    @else
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                    @endif
                </div>
                <div>
                    <div style="font-weight:640;font-size:15px">
                        {{ $ok ? 'Archive authenticated and safe to restore' : 'Archive REJECTED — do not restore' }}
                    </div>
                    <div style="font-size:13px;color:var(--text-2);margin-top:3px">
                        {{ $ok
                            ? 'Signature and checksums match. This archive was produced by this installation.'
                            : 'One or more mandatory checks failed. See below.' }}
                    </div>
                </div>
            </div>
        </div>

        <div class="grid g12" style="margin-bottom:16px">
            <div class="card span7">
                <div class="card-head"><div><div class="card-title">Compatibility checks</div></div></div>
                <div class="card-body" style="padding-top:8px">
                    @foreach ($inspection['validation']['checks'] as $check)
                        <div class="srow">
                            <span class="status-dot {{ $check['ok'] ? 'ok' : 'down' }}"></span>
                            <div class="srow-txt">
                                <div class="srow-name">{{ $check['label'] }}</div>
                                <div class="srow-sub">{{ $check['detail'] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card span5">
                <div class="card-head"><div><div class="card-title">Archive contents</div></div></div>
                <div class="card-body" style="padding-top:8px">
                    <div class="srow"><div class="srow-txt"><div class="srow-name">Snapshot taken</div>
                        <div class="srow-sub">{{ $manifest['snapshot_at'] ?? '—' }} UTC</div></div></div>
                    <div class="srow"><div class="srow-txt"><div class="srow-name">Projects</div>
                        <div class="srow-sub">{{ $manifest['counts']['projects'] ?? 0 }} rows (including recycled)</div></div></div>
                    <div class="srow"><div class="srow-txt"><div class="srow-name">Diagrams</div>
                        <div class="srow-sub">{{ $manifest['counts']['diagrams'] ?? 0 }} rows · {{ $manifest['diagram_files'] ?? 0 }} files</div></div></div>
                    <div class="srow"><div class="srow-txt"><div class="srow-name">Services / connections</div>
                        <div class="srow-sub">{{ $manifest['counts']['services'] ?? 0 }} / {{ $manifest['counts']['service_connections'] ?? 0 }}</div></div></div>
                    <div class="srow"><div class="srow-txt"><div class="srow-name">PostgreSQL</div>
                        <div class="srow-sub">{{ $manifest['database']['server_version'] ?? '—' }}</div></div></div>
                    <div class="srow"><div class="srow-txt"><div class="srow-name">Schema</div>
                        <div class="srow-sub conn-path">{{ $manifest['application']['last_migration'] ?? '—' }}</div></div></div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <div>
                    <div class="card-title">Operator recovery command</div>
                    <div class="card-sub">Run on the application server as the operator account</div>
                </div>
            </div>
            <div class="card-body">
                @if ($ok)
                    <p style="font-size:13.5px;color:var(--text-2);margin-bottom:12px;line-height:1.6">
                        Restore is not exposed through this interface. The web application cannot replace the
                        database it is serving from, and it does not hold the privileges required. Run the
                        command below in a terminal; it re-verifies this archive before touching anything.
                    </p>

                    <div style="background:#0d1222;border-radius:10px;padding:15px 16px;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px;color:#cfd5e4;line-height:1.9;overflow-x:auto">
                        <div style="color:#6b7694"># 1. operator credentials (never stored in .env)</div>
                        <div>export DB_RESTORE_USERNAME=ayilarc_restore</div>
                        <div>export DB_RESTORE_PASSWORD=<span style="color:#6b7694">••••••••</span></div>
                        <div style="color:#6b7694;margin-top:9px"># 2. dry run — authenticates, changes nothing</div>
                        <div>{{ $command }} --validate-only</div>
                        <div style="color:#6b7694;margin-top:9px"># 3. perform the restore</div>
                        <div style="color:#a5b4fc">{{ $command }}</div>
                    </div>

                    <div style="margin-top:14px;font-size:13px;color:var(--text-2);line-height:1.7">
                        <b>What that command does:</b> takes a fresh safety backup → enters maintenance mode →
                        restores into a <i>new</i> database and <i>new</i> diagram directory → verifies row counts,
                        required tables and every database-to-file reference → switches over only if all checks
                        pass → restarts queue workers → keeps the previous database and files for rollback.
                    </div>
                @else
                    <div style="font-size:13.5px;color:#be123c">
                        No recovery command is offered for an archive that failed validation.
                        A failing signature means the archive was not produced by this installation or has been
                        altered since; restoring it could execute attacker-controlled SQL.
                    </div>
                @endif
            </div>
        </div>
    @endif
@endsection
