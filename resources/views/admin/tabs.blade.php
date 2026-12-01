@php
    $adminTabs = [
        'users' => 'Users',
        'clients' => 'Clients',
        'types' => 'Project Types',
        'environments' => 'Environments',
        'services' => 'Service Catalog',
        'audit' => 'Audit Log',
    ];
@endphp

<div class="tabs">
    @foreach ($adminTabs as $key => $label)
        <a href="{{ route('admin.index', ['tab' => $key], false) }}" class="tab {{ $tab === $key ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
</div>
