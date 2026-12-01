<header class="topbar">
    <button class="icon-btn hamburger" data-toggle-sidebar aria-label="Toggle navigation">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>

    <div class="crumbs">
        <span>AyilArc</span><span>/</span><b>@yield('title', 'Home')</b>
    </div>

    <form class="topbar-search" method="GET" action="{{ route('projects.index', [], false) }}">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/></svg>
        <input type="search" name="search" placeholder="Search projects, diagrams, services…" value="{{ request('search') }}">
    </form>

    <button class="icon-btn" title="Notifications" onclick="toast('No new notifications')">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8.5a6 6 0 0 0-12 0c0 6-2.5 7.5-2.5 7.5h17S18 14.5 18 8.5"/><path d="M13.7 20a2 2 0 0 1-3.4 0"/></svg>
        <span class="dot-alert"></span>
    </button>

    <div class="user-menu-wrap" data-user-menu-wrap>
        <button class="user-menu-trigger" type="button" data-user-menu-toggle aria-haspopup="true" aria-controls="account-menu" aria-expanded="false">
            <span class="topbar-username">{{ auth()->user()->name }}</span>
            <span class="avatar" aria-hidden="true">{{ auth()->user()->initials() }}</span>
            <svg class="user-menu-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </button>
        <div class="user-menu" id="account-menu" data-user-menu role="menu" hidden>
            <div class="user-menu-summary">
                <strong>{{ auth()->user()->name }}</strong>
                <span>{{ auth()->user()->roleLabel() }}</span>
            </div>
            <form method="POST" action="{{ route('logout', [], false) }}">
                @csrf
                <button type="submit" role="menuitem">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5.5A1.5 1.5 0 0 1 4 19.5v-15A1.5 1.5 0 0 1 5.5 3H9"/><path d="m16 16 4-4-4-4"/><path d="M20 12H9"/></svg>
                    Sign out
                </button>
            </form>
        </div>
    </div>
</header>
