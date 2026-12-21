@php
    $tenant = filament()->getTenant();
    $message = $tenant instanceof \App\Models\Tenant
        ? app(\App\Support\TenantAccess::class)->graceWarning($tenant)
        : null;
@endphp
@if (! empty($message))
    <div class="grace-banner" role="status" style="margin: 1rem 1rem 0; padding: 0.85rem 1rem; border-radius: 0.75rem; background: #FEF3C7; color: #78350F; font-weight: 700;">{{ $message }}</div>
@endif
