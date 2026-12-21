<?php

namespace App\Billing;

use App\Enums\PlanInterval;
use App\Models\Tenant;

final class SubscriptionExtension
{
    public function extend(Tenant $tenant, PlanInterval $interval): void
    {
        if ($tenant->is_freepass) {
            return;
        }

        $calendar = app(SubscriptionCalendar::class);
        $ends = $calendar->addInterval($calendar->anchor($tenant), $interval);

        $tenant->subscription_ends_at = $ends->toDateString();
        $tenant->grace_ends_at = $calendar->graceEnd($ends)->toDateString();
        $tenant->save();
    }
}
