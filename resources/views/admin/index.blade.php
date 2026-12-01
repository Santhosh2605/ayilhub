@extends('layouts.app')
@section('title', 'Administration')

@php
    $tabs = [
        'users' => 'Users',
        'clients' => 'Clients',
        'types' => 'Project Types',
        'environments' => 'Environments',
        'services' => 'Service Catalog',
        'audit' => 'Audit Log',
    ];
    $createRoute = match ($tab) {
        'users' => 'admin.users.create',
        'clients' => 'admin.clients.create',
        'types' => 'admin.project-types.create',
        'environments' => 'admin.environments.create',
        'services' => 'admin.services.create',
        default => null,
    };
    $createLabel = match ($tab) {
        'users' => 'User',
        'clients' => 'Client',
        'types' => 'Project type',
        'environments' => 'Environment',
        'services' => 'Service',
        default => null,
    };
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">Administration</h1>
            <p class="page-sub">Manage users, roles and reference data for the architecture registry.</p>
        </div>
    </div>

    @include('admin.tabs')

    @if ($errors->any())
        <div class="alert alert-err" style="margin-bottom:16px">
            @foreach ($errors->all() as $message)
                <div>{{ $message }}</div>
            @endforeach
        </div>
    @endif

    <div class="grid g12 kpi-row" style="margin-bottom:16px">
        <div class="card kpi span3"><div class="kpi-label">Active users</div><div class="kpi-val" style="font-size:24px;margin:8px 0 0">{{ $counts['users'] }}</div></div>
        <div class="card kpi span3"><div class="kpi-label">Deactivated</div><div class="kpi-val" style="font-size:24px;margin:8px 0 0">{{ $counts['inactive'] }}</div></div>
        <div class="card kpi span3"><div class="kpi-label">Roles defined</div><div class="kpi-val" style="font-size:24px;margin:8px 0 0">{{ $counts['roles'] }}</div></div>
        <div class="card kpi span3"><div class="kpi-label">Clients</div><div class="kpi-val" style="font-size:24px;margin:8px 0 0">{{ $counts['clients'] }}</div></div>
    </div>

    <div class="card" style="overflow:hidden">
        <div class="card-head">
            <div><div class="card-title">{{ $tabs[$tab] }}</div>
                <div class="card-sub">
                    {{ match ($tab) {
                        'users' => 'Internal network accounts',
                        'clients' => 'Organisations these projects belong to',
                        'types' => 'Reference data driving the dashboard breakdown',
                        'environments' => 'Manage deployment environments available to projects, services and diagrams',
                        'services' => 'Every registered service across all projects',
                        'audit' => 'Immutable record of user actions',
                        'bin' => 'Deleted diagrams, recoverable for '.config('ayilarc.uploads.recycle_bin_days').' days',
                    } }}
                </div>
            </div>
            @if ($createRoute)
                <a class="btn btn-primary btn-sm" href="{{ route($createRoute, [], false) }}">Create {{ $createLabel }}</a>
            @endif
        </div>

        @if ($tab === 'users')
            <table class="tbl">
                <thead><tr><th style="width:25%">User</th><th>Role</th><th>Department</th><th style="text-align:right">Projects</th><th>Last active</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td><div class="cell-main">
                                <div class="avatar">{{ $user->initials() }}</div>
                                <div><div class="cell-name">{{ $user->name }}</div><div class="cell-sub">{{ $user->email }}</div></div>
                            </div></td>
                            <td><span class="pill {{ $user->isAdministrator() ? 'p-violet' : 'p-slate' }}">{{ $user->roleLabel() }}</span></td>
                            <td style="color:var(--text-2)">{{ $user->department ?? '—' }}</td>
                            <td class="num" style="text-align:right;color:var(--text-2)">{{ $user->owned_projects_count }}</td>
                            <td style="color:var(--muted);font-size:12.5px">{{ $user->last_active_at?->diffForHumans() ?? 'Never' }}</td>
                            <td><span class="pill {{ $user->is_active ? 'p-emerald' : 'p-slate' }}"><span class="pill-dot" style="background:currentColor"></span>{{ $user->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td><div style="display:flex;gap:6px;align-items:center">
                                <a class="btn btn-ghost btn-sm" href="{{ route('admin.users.edit', $user, false) }}">Edit</a>
                                <form method="POST" action="{{ route('admin.users.destroy', $user, false) }}" onsubmit="return confirm('Delete this user?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-ghost btn-sm" type="submit">Delete</button>
                                </form>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

        @elseif ($tab === 'clients')
            <table class="tbl">
                <thead><tr><th style="width:24%">Client</th><th>Code</th><th>Industry</th><th>Primary contact</th><th style="text-align:right">Projects</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @foreach ($clients as $client)
                        <tr>
                            <td><div class="cell-main">
                                <div class="proj-ico" style="background:linear-gradient(135deg,#94a3b8,#475569)">{{ $client->initials() }}</div>
                                <div class="cell-name">{{ $client->name }}</div>
                            </div></td>
                            <td class="conn-path">{{ $client->code }}</td>
                            <td style="color:var(--text-2)">{{ $client->industry ?? '—' }}</td>
                            <td style="color:var(--text-2)">{{ $client->contact_name ?? '—' }}<div class="cell-sub">{{ $client->contact_email }}</div></td>
                            <td class="num" style="text-align:right">{{ $client->projects_count }}</td>
                            <td><span class="pill {{ $client->is_active ? 'p-emerald' : 'p-slate' }}">{{ $client->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td><div style="display:flex;gap:6px;align-items:center">
                                <a class="btn btn-ghost btn-sm" href="{{ route('admin.clients.edit', $client, false) }}">Edit</a>
                                <form method="POST" action="{{ route('admin.clients.destroy', $client, false) }}" onsubmit="return confirm('Delete this client?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-ghost btn-sm" type="submit">Delete</button>
                                </form>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

        @elseif ($tab === 'types')
            <table class="tbl">
                <thead><tr><th style="width:22%">Type</th><th>Slug</th><th>Colour</th><th>Description</th><th style="text-align:right">Projects</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @foreach ($types as $type)
                        <tr>
                            <td><div class="cell-main">
                                <span class="swatch" style="width:12px;height:12px;background:{{ $type->hex() }}"></span>
                                <span class="cell-name">{{ $type->name }}</span>
                            </div></td>
                            <td class="conn-path">{{ $type->slug }}</td>
                            <td><span class="pill" style="background:{{ $type->hex() }}1a;color:{{ $type->hex() }}">{{ $type->color }}</span></td>
                            <td style="color:var(--muted);font-size:12.5px">{{ $type->description }}</td>
                            <td class="num" style="text-align:right">{{ $type->projects_count }}</td>
                            <td><span class="pill {{ $type->is_active ? 'p-emerald' : 'p-slate' }}">{{ $type->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td><div style="display:flex;gap:6px;align-items:center">
                                <a class="btn btn-ghost btn-sm" href="{{ route('admin.project-types.edit', $type, false) }}">Edit</a>
                                <form method="POST" action="{{ route('admin.project-types.destroy', $type, false) }}" onsubmit="return confirm('Delete this project type?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-ghost btn-sm" type="submit">Delete</button>
                                </form>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

        @elseif ($tab === 'environments')
            <table class="tbl">
                <thead><tr><th>Environment</th><th>Internal code</th><th style="text-align:right">Projects</th><th>Sort order</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @foreach ($environments as $environment)
                        <tr>
                            <td class="cell-name">{{ $environment->name }}</td>
                            <td class="conn-path">{{ $environment->code }}</td>
                            <td class="num" style="text-align:right">{{ $environment->projects_count }}</td>
                            <td style="color:var(--text-2)">{{ $environment->sort_order }}</td>
                            <td><span class="pill {{ $environment->is_active ? 'p-emerald' : 'p-slate' }}">{{ $environment->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td><div style="display:flex;gap:6px;align-items:center">
                                <a class="btn btn-ghost btn-sm" href="{{ route('admin.environments.edit', $environment, false) }}">Edit</a>
                                <form method="POST" action="{{ route('admin.environments.destroy', $environment, false) }}" onsubmit="return confirm('Delete this environment?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-ghost btn-sm" type="submit">Delete</button>
                                </form>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

        @elseif ($tab === 'services')
            <table class="tbl">
                <thead><tr><th style="width:20%">Service</th><th>Project</th><th>Kind</th><th>Endpoint</th><th>Environment</th><th>Status</th><th>Actions</th><th>Owner team</th></tr></thead>
                <tbody>
                    @foreach ($services as $service)
                        <tr>
                            <td class="cell-name">{{ $service->name }}</td>
                            <td style="color:var(--text-2)">{{ $service->project?->name ?? 'Deleted project' }}<div class="cell-sub">{{ $service->project?->client?->name ?? '' }}</div></td>
                            <td><span class="pill p-slate">{{ ucfirst($service->kind) }}</span></td>
                            <td class="conn-path">{{ $service->endpoint() ?? '—' }}</td>
                            <td style="color:var(--text-2)">{{ $service->environmentLabel() }}</td>
                            <td><span class="pill {{ $service->is_active ? 'p-emerald' : 'p-slate' }}">{{ $service->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td><div style="display:flex;gap:6px;align-items:center">
                                <a class="btn btn-ghost btn-sm" href="{{ route('admin.services.edit', $service, false) }}">Edit</a>
                                <form method="POST" action="{{ route('admin.services.destroy', $service, false) }}" onsubmit="return confirm('Delete this service?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-ghost btn-sm" type="submit">Delete</button>
                                </form>
                            </div></td>
                            <td style="color:var(--muted);font-size:12.5px">{{ $service->owner_team ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

        @elseif ($tab === 'audit')
            <table class="tbl">
                <thead><tr><th style="width:20%">When</th><th>User</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
                <tbody>
                    @foreach ($audit as $entry)
                        <tr>
                            <td style="color:var(--muted);font-size:12.5px">{{ $entry->created_at->format('d M Y H:i') }}</td>
                            <td class="cell-name">{{ $entry->user?->name ?? 'System' }}</td>
                            <td><span class="pill p-slate">{{ $entry->action }}</span></td>
                            <td style="color:var(--text-2)">{!! str(e($entry->description))->replaceMatches('/\*\*(.+?)\*\*/', '<b>$1</b>') !!}</td>
                            <td class="conn-path">{{ $entry->ip_address ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

        @else
            <table class="tbl">
                <thead><tr><th style="width:32%">Diagram</th><th>Project</th><th>Deleted</th><th>Purges in</th><th></th></tr></thead>
                <tbody>
                    @forelse ($bin as $diagram)
                        @php $daysLeft = config('ayilarc.uploads.recycle_bin_days') - $diagram->deleted_at->diffInDays(now()); @endphp
                        <tr>
                            <td class="cell-name">{{ $diagram->title }}<div class="cell-sub">{{ $diagram->formatLabel() }} · {{ $diagram->humanSize() }}</div></td>
                            <td style="color:var(--text-2)">{{ $diagram->project->name }}</td>
                            <td style="color:var(--muted);font-size:12.5px">{{ $diagram->deleted_at->diffForHumans() }}</td>
                            <td><span class="pill {{ $daysLeft <= 7 ? 'p-rose' : 'p-slate' }}">{{ max((int) $daysLeft, 0) }} days</span></td>
                            <td>
                                <form method="POST" action="{{ route('diagrams.restore', $diagram->id, false) }}" style="display:flex;justify-content:flex-end">
                                    @csrf
                                    <button class="btn btn-ghost btn-sm">Restore</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty">
                            <div class="empty-ico"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16"/><path d="M6.5 7l.8 12.1A1.5 1.5 0 0 0 8.8 20.5h6.4a1.5 1.5 0 0 0 1.5-1.4L17.5 7"/></svg></div>
                            <div style="font-weight:600">Recycle bin is empty</div>
                        </div></td></tr>
                    @endforelse
                </tbody>
            </table>
        @endif
    </div>

    @if ($tab === 'users')      <div class="pager">{{ $users->links('partials.pagination') }}</div>
    @elseif ($tab === 'clients') <div class="pager">{{ $clients->links('partials.pagination') }}</div>
    @elseif ($tab === 'services')<div class="pager">{{ $services->links('partials.pagination') }}</div>
    @elseif ($tab === 'audit')   <div class="pager">{{ $audit->links('partials.pagination') }}</div>
    @elseif ($tab === 'bin')     <div class="pager">{{ $bin->links('partials.pagination') }}</div>
    @endif
@endsection
