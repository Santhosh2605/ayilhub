<div class="ovl" id="deleteModal">
    <div class="modal" style="max-width:430px">
        <div class="modal-body" style="text-align:center;padding:28px 24px 20px">
            <div style="width:50px;height:50px;border-radius:14px;background:#fff0f3;color:#e11d48;display:grid;place-items:center;margin:0 auto 14px">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16"/><path d="M9.5 7V5.5A1.5 1.5 0 0 1 11 4h2a1.5 1.5 0 0 1 1.5 1.5V7"/><path d="M6.5 7l.8 12.1A1.5 1.5 0 0 0 8.8 20.5h6.4a1.5 1.5 0 0 0 1.5-1.4L17.5 7"/><path d="M10.5 11v5.5M13.5 11v5.5"/></svg>
            </div>
            <div style="font-size:16px;font-weight:650;letter-spacing:-.2px">Delete this diagram?</div>
            <div style="font-size:13px;color:var(--muted);margin-top:7px;line-height:1.55">
                <b id="delName" style="color:var(--text)"></b> will be moved to the recycle bin and can be restored within
                {{ config('ayilarc.uploads.recycle_bin_days') }} days.
            </div>
        </div>
        <div class="modal-foot" style="justify-content:center">
            <button type="button" class="btn btn-ghost" data-close-modal="deleteModal">Cancel</button>
            <form method="POST" id="deleteForm" action="">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger">Delete diagram</button>
            </form>
        </div>
    </div>
</div>
