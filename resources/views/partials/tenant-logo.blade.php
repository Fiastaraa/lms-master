@php
    $logoUrl = $tenant instanceof \App\Models\Tenant ? $tenant->logoUrl() : null;
    $tenantName = $tenant instanceof \App\Models\Tenant ? $tenant->name : config('app.name', 'LMS Master');
    $initials = mb_strtoupper(mb_substr(trim($tenantName), 0, 2));
@endphp
<div class="tenant-logo-slot" data-tenant-logo-slot>
    @if ($logoUrl)
        <img class="tenant-logo-img" src="{{ $logoUrl }}" alt="Logo {{ $tenantName }}">
    @else
        <span class="tenant-logo-badge" aria-hidden="true">{{ $initials }}</span>
    @endif
    <span class="tenant-logo-name">{{ $tenantName }}</span>
</div>
