<?php

namespace App\Billing;

use App\Models\Tenant;

/**
 * Jalan sekali sehari dari cron `schedule:run`.
 *
 * Tidak mengubah status tenant menjadi nonaktif pada subscription_ends_at.
 * Akses tetap penuh sampai grace_ends_at, lalu middleware login yang memblokir.
 */
final class SubscriptionCycle
{
    public function run(): string
    {
        $invoices = 0;
        $reminders = 0;

        foreach (app(InvoiceSchedule::class)->dueTenants() as $tenant) {
            $this->maintainGrace($tenant);
            $tenant->refresh()->load('plan');

            $invoice = app(IssueInvoice::class)->issueRenewalIfDue($tenant);

            if ($invoice?->wasRecentlyCreated) {
                $invoices++;
            }

            $reminders += app(SubscriptionReminderSender::class)->sendDue($tenant);
        }

        return "Invoice baru: {$invoices}. Pengingat: {$reminders}.";
    }

    private function maintainGrace(Tenant $tenant): void
    {
        if ($tenant->is_freepass || $tenant->plan?->is_freepass) {
            return;
        }

        if ($tenant->subscription_ends_at === null) {
            return;
        }

        $expected = app(SubscriptionCalendar::class)->graceEnd($tenant->subscription_ends_at);

        if ($tenant->grace_ends_at !== null && $tenant->grace_ends_at->isSameDay($expected)) {
            return;
        }

        $tenant->grace_ends_at = $expected->toDateString();
        $tenant->save();
    }
}
