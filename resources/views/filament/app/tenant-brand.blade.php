@php
    $tenant = filament()->getTenant();
@endphp

@if ($tenant instanceof \App\Models\Tenant)
    <div class="tenant-brand" data-tenant-slug="{{ $tenant->slug }}" style="display:flex;align-items:center;gap:.75rem;padding:.75rem 1rem;">
        @if ($logo = $tenant->logoUrl())
            <img src="{{ $logo }}" alt="Logo {{ $tenant->name }}" style="height:2rem;width:auto;">
        @endif
        <span class="tenant-brand-name" style="font-weight:600;color: {{ $tenant->brandColor('primary') }};">{{ $tenant->name }}</span>
    </div>
    <style>
        :root {
            --tenant-primary: {{ $tenant->brandColor('primary') }};
            --tenant-secondary: {{ $tenant->brandColor('secondary') }};
        }
    </style>
@endif
