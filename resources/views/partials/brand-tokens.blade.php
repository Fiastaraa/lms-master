@php
    $primary = $tenant instanceof \App\Models\Tenant ? $tenant->brandColor('primary') : '#1D4ED8';
    $secondary = $tenant instanceof \App\Models\Tenant ? $tenant->brandColor('secondary') : '#0EA5E9';
@endphp
<style>
    :root {
        --brand-primary: {{ $primary }};
        --brand-secondary: {{ $secondary }};
        --color-primary: {{ $primary }};
        --color-secondary: {{ $secondary }};
    }
</style>
