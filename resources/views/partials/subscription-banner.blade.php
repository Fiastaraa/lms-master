@php
    use App\Billing\SubscriptionNotice;
    use App\Models\Tenant;

    $bannerTenant = ($tenant ?? null) instanceof Tenant ? $tenant : null;

    if (! $bannerTenant instanceof Tenant && app()->bound('filament')) {
        $current = filament()->getTenant();
        $bannerTenant = $current instanceof Tenant ? $current : null;
    }

    $subscriptionNotice = $bannerTenant instanceof Tenant
        ? app(SubscriptionNotice::class)->message($bannerTenant)
        : null;
@endphp

@if (filled($subscriptionNotice))
    <div class="subscription-banner" role="status">{{ $subscriptionNotice }}</div>
@endif
