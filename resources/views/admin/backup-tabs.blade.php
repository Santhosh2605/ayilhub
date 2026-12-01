@php
    $backupManagementTabs = [
        'backups' => 'Backups',
        'bin' => 'Recycle Bin',
    ];
@endphp

<div class="tabs">
    @foreach ($backupManagementTabs as $key => $label)
        <a href="{{ route('admin.index', ['tab' => 'backup-management', 'section' => $key], false) }}" class="tab {{ $section === $key ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
</div>
