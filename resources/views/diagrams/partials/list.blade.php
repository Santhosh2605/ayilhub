<div class="card dlist" style="overflow:hidden">
    <table class="tbl">
        <thead>
            <tr>
                <th style="width:34%">Diagram</th>
                <th>Project</th>
                <th>Type</th>
                <th>Version</th>
                <th>Format</th>
                <th style="text-align:right">Size</th>
                <th>Uploaded</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($diagrams as $diagram)
                <tr>
                    <td>
                        <div class="cell-main">
                            <div class="dl-thumb" data-open-diagram="{{ $diagram->id }}">
                                @if ($diagram->isInlineViewable())
                                    <img src="{{ route('diagrams.file', $diagram, false) }}" alt="{{ $diagram->title }}" loading="lazy">
                                @else
                                    @include('partials.file-glyph', ['extension' => $diagram->formatLabel()])
                                @endif
                            </div>
                            <div>
                                <div class="cell-name">{{ $diagram->title }}</div>
                                <div class="cell-sub">by {{ $diagram->uploader?->name ?? 'Unknown' }}</div>
                            </div>
                        </div>
                    </td>
                    <td style="color:var(--text-2)">
                        <a href="{{ route('projects.show', $diagram->project, false) }}">{{ $diagram->project->name }}</a>
                    </td>
                    <td><span class="pill p-slate">{{ $diagram->typeLabel() }}</span></td>
                    <td><span class="pill p-sky">{{ $diagram->version }}</span></td>
                    <td style="color:var(--muted)">{{ $diagram->formatLabel() }}</td>
                    <td class="num" style="color:var(--muted);text-align:right">{{ $diagram->humanSize() }}</td>
                    <td style="color:var(--muted);font-size:12.5px">{{ $diagram->created_at->format('d M Y') }}</td>
                    <td>
                        <div class="row-actions">
                            <button class="mini-btn" title="Maximize" data-open-diagram="{{ $diagram->id }}">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3H3v6M15 21h6v-6M21 9V3h-6M3 15v6h6"/></svg>
                            </button>
                            <a class="mini-btn" title="Download" href="{{ route('diagrams.download', $diagram, false) }}">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3"/><path d="m7 10 5 5 5-5"/><path d="M4 17v2.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V17"/></svg>
                            </a>
                            @can('manage-diagrams')
                                <button class="mini-btn danger" title="Delete"
                                        data-delete-url="{{ route('diagrams.destroy', $diagram, false) }}"
                                        data-delete-name="{{ $diagram->title }}">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16"/><path d="M9.5 7V5.5A1.5 1.5 0 0 1 11 4h2a1.5 1.5 0 0 1 1.5 1.5V7"/><path d="M6.5 7l.8 12.1A1.5 1.5 0 0 0 8.8 20.5h6.4a1.5 1.5 0 0 0 1.5-1.4L17.5 7"/></svg>
                                </button>
                            @endcan
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
