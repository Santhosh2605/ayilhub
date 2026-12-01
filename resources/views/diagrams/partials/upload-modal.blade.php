@php
    $maxMb = round(config('ayilarc.uploads.max_size_kb') / 1024);
    $allowed = strtoupper(implode(', ', config('ayilarc.uploads.allowed_extensions')));
    $accept = '.'.implode(',.', config('ayilarc.uploads.allowed_extensions'));

    // Only repopulate the form when the upload bounced back with errors —
    // otherwise a successful upload leaves stale values in the reopened modal.
    $repopulate = $errors->any();
    $keep = fn (string $field, $default = null) => $repopulate ? old($field, $default) : $default;
@endphp

<div class="ovl {{ $errors->any() ? 'open' : '' }}" id="uploadModal">
    <form class="modal" style="max-width:580px" method="POST" action="{{ route('diagrams.store', [], false) }}" enctype="multipart/form-data">
        @csrf

        <div class="modal-head">
            <div>
                <div class="modal-title">Upload architecture diagram</div>
                <div class="modal-sub">Attach a diagram to a client project</div>
            </div>
            <button type="button" class="x-btn" data-close-modal="uploadModal">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="modal-body">
            <div class="dropzone" id="dropzone">
                <div class="dz-ico">
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M4 18v1.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V18"/></svg>
                </div>
                <div data-dz-label>
                    <div class="dz-title">Drop your file here, or <span style="color:var(--primary)">browse</span></div>
                    <div class="dz-sub">{{ $allowed }} — up to {{ $maxMb }} MB</div>
                </div>
                <input type="file" name="file" id="fileInput" accept="{{ $accept }}" hidden required>
            </div>
            @error('file') <div class="err-msg" style="margin-top:8px">{{ $message }}</div> @enderror

            <div class="form-grid" style="margin-top:18px">
                <div class="fg full">
                    <label class="lbl" for="title">Diagram title</label>
                    <input class="inp @error('title') err @enderror" id="title" name="title"
                           value="{{ $keep('title') }}" placeholder="e.g. Payment Flow — End to End" required>
                    @error('title') <span class="err-msg">{{ $message }}</span> @enderror
                </div>

                <div class="fg">
                    <label class="lbl" for="project_id">Project</label>
                    <select class="select" id="project_id" name="project_id" style="height:38px" required>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}" @selected($keep('project_id', $filters['project'] ?? null) == $project->id)>{{ $project->name }}</option>
                        @endforeach
                    </select>
                    @error('project_id') <span class="err-msg">{{ $message }}</span> @enderror
                </div>

                <div class="fg">
                    <label class="lbl" for="diagram_type">Diagram type</label>
                    <select class="select" id="diagram_type" name="diagram_type" style="height:38px">
                        @foreach (\App\Models\Diagram::TYPES as $key => $label)
                            <option value="{{ $key }}" @selected($keep('diagram_type') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="fg">
                    <label class="lbl" for="version">Version</label>
                    <input class="inp @error('version') err @enderror" id="version" name="version" value="{{ $keep('version', 'v1.0') }}" required>
                    @error('version') <span class="err-msg">{{ $message }}</span> @enderror
                </div>

                <div class="fg">
                    <label class="lbl" for="environment">Environment</label>
                    <select class="select" id="environment" name="environment" style="height:38px">
                        @foreach ($environments as $environment)
                            <option value="{{ $environment->code }}" @selected($keep('environment', 'production') === $environment->code)>{{ $environment->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="fg full">
                    <label class="lbl" for="description">Description <span style="color:var(--muted);font-weight:400">(optional)</span></label>
                    <textarea class="ta" id="description" name="description" placeholder="Short note about what this diagram covers…">{{ $keep('description') }}</textarea>
                </div>
            </div>

            @if (config('ayilarc.uploads.keep_versions'))
                <p class="hint" style="margin-top:12px">
                    Version history is on: uploading the same title again keeps the previous revision and marks it superseded.
                </p>
            @endif
        </div>

        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" data-close-modal="uploadModal">Cancel</button>
            <button type="submit" class="btn btn-primary">Upload diagram</button>
        </div>
    </form>
</div>
