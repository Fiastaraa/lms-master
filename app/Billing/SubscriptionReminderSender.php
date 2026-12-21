<?php

namespace App\Billing;

use App\Enums\SubscriptionReminderKind;
use App\Mail\SubscriptionReminderMail;
use App\Models\SubscriptionReminder;
use App\Models\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

final class SubscriptionReminderSender
{
    public function sendDue(Tenant $tenant): int
    {
        if (! app(InvoiceSchedule::class)->shouldSchedule($tenant)) {
            return 0;
        }

        $email = app(TenantBillingContact::class)->email($tenant);

        if ($email === null) {
            return 0;
        }

        $sent = 0;

        foreach ($this->dueKinds($tenant) as [$kind, $anchor]) {
            $sent += $this->sendOnce($tenant, $email, $kind, $anchor);
        }

        return $sent;
    }

    /**
     * @return list<array{0: SubscriptionReminderKind, 1: Carbon}>
     */
    private function dueKinds(Tenant $tenant): array
    {
        $due = [];
        $today = today();

        if (
            $tenant->subscription_ends_at !== null
            && $today->isSameDay($tenant->subscription_ends_at->copy()->addDay())
        ) {
            $due[] = [SubscriptionReminderKind::GraceStarted, $tenant->subscription_ends_at->copy()->startOfDay()];
        }

        if ($tenant->grace_ends_at === null) {
            return $due;
        }

        $grace = $tenant->grace_ends_at->copy()->startOfDay();

        foreach ([
            30 => SubscriptionReminderKind::Days30,
            14 => SubscriptionReminderKind::Days14,
            7 => SubscriptionReminderKind::Days7,
            1 => SubscriptionReminderKind::Day1,
        ] as $days => $kind) {
            if ($today->isSameDay($grace->copy()->subDays($days))) {
                $due[] = [$kind, $grace->copy()];
            }
        }

        return $due;
    }

    private function sendOnce(Tenant $tenant, string $email, SubscriptionReminderKind $kind, Carbon $anchor): int
    {
        $anchorOn = $anchor->toDateString();

        $alreadySent = SubscriptionReminder::query()
            ->where('tenant_id', $tenant->id)
            ->where('kind', $kind->value)
            ->whereDate('anchor_on', $anchorOn)
            ->exists();

        if ($alreadySent) {
            return 0;
        }

        try {
            SubscriptionReminder::query()->create([
                'tenant_id' => $tenant->id,
                'kind' => $kind,
                'anchor_on' => $anchorOn,
                'sent_on' => today()->toDateString(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return 0;
        }

        Mail::to($email)->queue(new SubscriptionReminderMail($tenant, $kind));

        return 1;
    }
}
