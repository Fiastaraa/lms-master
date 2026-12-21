@php
    $tenant = filament()->getTenant();
@endphp

@if ($tenant instanceof \App\Models\Tenant)
    <span class="tenant-brand" data-tenant-slug="{{ $tenant->slug }}">
        @if ($logo = $tenant->logoUrl())
            <img src="{{ $logo }}" alt="Logo {{ $tenant->name }}" class="tenant-brand-logo">
        @endif
        <span class="tenant-brand-name" style="color: {{ $tenant->brandColor('primary') }}">{{ $tenant->name }}</span>
    </span>
@endif
