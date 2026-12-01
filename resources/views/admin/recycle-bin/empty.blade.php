<div class="empty">
    <div class="empty-ico">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 7h16"/>
            <path d="M9.5 7V5.5A1.5 1.5 0 0 1 11 4h2a1.5 1.5 0 0 1 1.5 1.5V7"/>
            <path d="M6.5 7l.8 12.1A1.5 1.5 0 0 0 8.8 20.5h6.4a1.5 1.5 0 0 0 1.5-1.4L17.5 7"/>
        </svg>
    </div>
    <div style="font-weight:600">No deleted {{ $what }}</div>
    <div style="font-size:13px;color:var(--muted);margin-top:4px">
        Anything deleted appears here and stays recoverable for
        {{ config('archhub.uploads.recycle_bin_days') }} days.
    </div>
</div>
