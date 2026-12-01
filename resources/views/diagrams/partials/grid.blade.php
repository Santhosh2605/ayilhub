<div class="dg">
    @foreach ($diagrams as $diagram)
        <div class="dcard">
            <div class="dthumb" data-open-diagram="{{ $diagram->id }}">
                @if ($diagram->isInlineViewable())
                    <img src="{{ route('diagrams.file', $diagram, false) }}" alt="{{ $diagram->title }}" loading="lazy">
                @else
                    @include('partials.file-glyph', ['extension' => $diagram->formatLabel()])
                @endif
                <span class="dbadge">{{ $diagram->formatLabel() }}</span>
                <div class="dthumb-ov">
                    <span class="maxi">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3H3v6M15 21h6v-6M21 9V3h-6M3 15v6h6"/></svg>
                        Maximize
                    </span>
                </div>
            </div>

            <div class="dbody">
                <div class="dname">{{ $diagram->title }}</div>
                <a href="{{ route('projects.show', $diagram->project, false) }}" class="dproj">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7.5A1.5 1.5 0 0 1 4.5 6h4l2 2.5h9A1.5 1.5 0 0 1 21 10v8.5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5z"/></svg>
                    {{ $diagram->project->name }}
                </a>
                <div style="margin-top:9px">
                    <span class="pill p-slate">{{ $diagram->typeLabel() }}</span>
                    <span class="pill p-sky">{{ $diagram->version }}</span>
                    @unless ($diagram->is_current)
                        <span class="pill p-amber">superseded</span>
                    @endunless
                </div>
            </div>

            <div class="dfoot">
                <span>{{ $diagram->created_at->format('d M Y') }}</span><span>·</span><span>{{ $diagram->humanSize() }}</span>
                <div class="acts">
                    <button class="mini-btn" title="Maximize" data-open-diagram="{{ $diagram->id }}">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3H3v6M15 21h6v-6M21 9V3h-6M3 15v6h6"/></svg>
                    </button>
                    <a class="mini-btn" title="Download" href="{{ route('diagrams.download', $diagram, false) }}">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V17"/></svg>
                    </a>
                    @can('manage-diagrams')
                        <button class="mini-btn danger" title="Delete"
                                data-delete-url="{{ route('diagrams.destroy', $diagram, false) }}"
                                data-delete-name="{{ $diagram->title }}">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16"/><path d="M9.5 7V5.5A1.5 1.5 0 0 1 11 4h2a1.5 1.5 0 0 1 1.5 1.5V7"/><path d="M6.5 7l.8 12.1A1.5 1.5 0 0 0 8.8 20.5h6.4a1.5 1.5 0 0 0 1.5-1.4L17.5 7"/></svg>
                        </button>
                    @endcan
                </div>
            </div>
        </div>
    @endforeach
</div>
