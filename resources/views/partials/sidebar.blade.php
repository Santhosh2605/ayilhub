@php
    $projectCount = \App\Models\Project::count();
    $diagramCount = \App\Models\Diagram::count();
@endphp

<aside class="sidebar" id="sidebar">
    <script>
        try {
            if (window.innerWidth > 900 && localStorage.getItem('ayilarc-sidebar-collapsed') === '1') {
                document.currentScript.parentElement.classList.add('collapsed');
                document.body.classList.add('sidebar-collapsed');
            }
        } catch (_) {}
    </script>
    <div class="brand">
        <div class="brand-mark" data-tooltip="AyilArc">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="3" width="7" height="7" rx="1.6"/><rect x="14" y="3" width="7" height="7" rx="1.6"/>
                <rect x="14" y="14" width="7" height="7" rx="1.6"/><path d="M6.5 10v5.5a1.5 1.5 0 0 0 1.5 1.5h6"/>
            </svg>
        </div>
        <div class="brand-copy">
            <div class="brand-name">AyilArc</div>
            <div class="brand-sub">Architecture Registry</div>
        </div>
    </div>

    <nav class="nav">
        <a href="{{ route('dashboard', [], false) }}" data-tooltip="Home" class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.2 12 3l9 7.2V20a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 20z"/><path d="M9 21.5V13h6v8.5"/></svg>
            Home
        </a>
        <a href="{{ route('projects.index', [], false) }}" data-tooltip="Projects" class="nav-item {{ request()->routeIs('projects.*') ? 'active' : '' }}">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7.5A1.5 1.5 0 0 1 4.5 6h4l2 2.5h9A1.5 1.5 0 0 1 21 10v8.5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5z"/></svg>
            Projects
            <span class="nav-badge">{{ $projectCount }}</span>
        </a>
        <a href="{{ route('diagrams.index', [], false) }}" data-tooltip="Diagrams" class="nav-item {{ request()->routeIs('diagrams.*') ? 'active' : '' }}">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="6" rx="1.4"/><rect x="14" y="3" width="7" height="6" rx="1.4"/><rect x="8.5" y="15" width="7" height="6" rx="1.4"/><path d="M6.5 9v2.5a1.5 1.5 0 0 0 1.5 1.5h8a1.5 1.5 0 0 0 1.5-1.5V9"/><path d="M12 13v2"/></svg>
            Diagrams
            <span class="nav-badge">{{ $diagramCount }}</span>
        </a>

        <div class="nav-label">Workspace</div>
        <a href="{{ route('admin.index', ['tab' => 'services'], false) }}" data-tooltip="Service Connections" class="nav-item {{ request()->query('tab') === 'services' ? 'active' : '' }}">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="6" r="2.6"/><circle cx="18" cy="6" r="2.6"/><circle cx="12" cy="18" r="2.6"/><path d="M8.3 7.4 10.6 15.9M15.7 7.4 13.4 15.9M8.6 6h6.8"/></svg>
            Service Connections
        </a>
        <a href="{{ route('admin.index', ['tab' => 'audit'], false) }}" data-tooltip="Audit Log" class="nav-item {{ request()->query('tab') === 'audit' ? 'active' : '' }}">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
            Audit Log
        </a>
    </nav>

    <div class="nav-spacer"></div>

    <div class="nav-bottom">
        <nav class="nav" style="padding:0">
            @if (auth()->user()->isAdministrator())
                <a href="{{ route('admin.index', [], false) }}" data-tooltip="Administration" class="nav-item {{ (request()->routeIs('admin.index') && ! in_array(request()->query('tab'), ['services', 'audit', 'bin', 'backups', 'backup-management'])) || request()->routeIs('admin.users.*', 'admin.clients.*', 'admin.project-types.*', 'admin.services.*') ? 'active' : '' }}">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4 6.2v5.1c0 4.6 3.3 8.5 8 9.7 4.7-1.2 8-5.1 8-9.7V6.2z"/><path d="m9.3 12 1.9 1.9 3.6-3.8"/></svg>
                    Administration
                </a>
            @endif
            @if (auth()->user()->isAdministrator())
                <a href="{{ route('admin.index', ['tab' => 'backup-management'], false) }}" data-tooltip="Backup Management" class="nav-item {{ (request()->routeIs('admin.index') && in_array(request()->query('tab'), ['backup-management', 'backups', 'bin'])) || request()->routeIs('admin.backups.*', 'admin.recycle-bin.*') ? 'active' : '' }}">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="5.5" rx="1.5"/><path d="M5 9.5V19a1.5 1.5 0 0 0 1.5 1.5h11A1.5 1.5 0 0 0 19 19V9.5"/><path d="M10 13.5h4"/></svg>
                    Backup Management
                </a>
            @endif
            <a href="{{ route('settings.index', [], false) }}" data-tooltip="Settings" class="nav-item {{ request()->routeIs('settings.*') ? 'active' : '' }}">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-1.8-.3 1.6 1.6 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1A1.6 1.6 0 0 0 9 19.4a1.6 1.6 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0 .3-1.8 1.6 1.6 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1A1.6 1.6 0 0 0 4.6 9a1.6 1.6 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.6 1.6 0 0 0 1.8.3H9a1.6 1.6 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 1 1.5 1.6 1.6 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0-.3 1.8V9a1.6 1.6 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1z"/></svg>
                Settings
            </a>
            <button class="nav-item sidebar-collapse" type="button" data-toggle-sidebar-collapse data-tooltip="Collapse sidebar" aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m14 18-6-6 6-6"/></svg>
                <span class="sidebar-collapse-label">Collapse sidebar</span>
            </button>
        </nav>
    </div>
</aside>
