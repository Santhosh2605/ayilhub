<div class="lb" id="lightbox">
    <div class="lb-top">
        <button class="lb-btn lb-icon" id="lbClose" title="Close (Esc)">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
        <div style="min-width:0">
            <div class="lb-title" id="lbTitle">—</div>
            <div class="lb-sub" id="lbSub">—</div>
        </div>
        <div class="lb-acts">
            <a class="lb-btn" id="lbDownload" href="#">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V17"/></svg>
                Download
            </a>
            @can('manage-diagrams')
                <button class="lb-btn danger" id="lbDelete" data-delete-url="" data-delete-name="">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16"/><path d="M9.5 7V5.5A1.5 1.5 0 0 1 11 4h2a1.5 1.5 0 0 1 1.5 1.5V7"/><path d="M6.5 7l.8 12.1A1.5 1.5 0 0 0 8.8 20.5h6.4a1.5 1.5 0 0 0 1.5-1.4L17.5 7"/></svg>
                    Delete
                </button>
            @endcan
        </div>
    </div>

    <div class="lb-stage">
        <div class="lb-canvas" id="lbCanvas"></div>
    </div>

    <div class="lb-bottom">
        <div class="zoomctl">
            <button id="zoomOut" title="Zoom out"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 12h14"/></svg></button>
            <span class="zoomval" id="zoomVal">100%</span>
            <button id="zoomIn" title="Zoom in"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></button>
            <button id="zoomResetBtn" title="Reset zoom"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3.5 4.5V10H9"/></svg></button>
        </div>
        <span id="lbMeta">—</span>
        <span class="spacer" style="display:flex;align-items:center;gap:10px">
            <button class="lb-btn lb-icon" id="lbPrev" title="Previous (←)"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m14 6-6 6 6 6"/></svg></button>
            <span id="lbPos">—</span>
            <button class="lb-btn lb-icon" id="lbNext" title="Next (→)"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m10 6 6 6-6 6"/></svg></button>
        </span>
    </div>
</div>
