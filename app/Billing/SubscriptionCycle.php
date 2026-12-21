<?php

namespace App\Billing;

use App\Models\SubscriptionReminder;
use App\Models\Tenant;
use App\Notifications\SubscriptionReminderNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Tugas harian langganan berbayar.
 *
 * Invoice terbit paling awal H-7, dan tetap terbit bila hari itu terlewat
 * selama belum ada invoice terbuka. Akhir periode tidak memblokir akses:
 * grace_ends_at diisi atau dipertahankan (akhir periode + 3 bulan).
 * FreePass tidak masuk daftar tenant yang dijadwalkan.
 */
final class SubscriptionCycle
{
    public function __construct(
        private readonly InvoiceSchedule $schedule,
        private readonly InvoiceIssuer $issuer,
    ) {}

    /**
     * @return array{issued: int, reminded: int}
     */
    public function run(?CarbonInterface $today = null): array
    {
        $today = CarbonImmutable::parse($today ?? today())->startOfDay();
        $issued = 0;
        $reminded = 0;

        foreach ($this->schedule->dueTenants() as $tenant) {
            $this->ensureGrace($tenant, $today);

            if ($this->issueIfDue($tenant, $today)) {
                $issued++;
            }

            $reminded += $this->remind($tenant->fresh() ?? $tenant, $today);
        }

        return [
            'issued' => $issued,
            'reminded' => $reminded,
        ];
    }

    private function ensureGrace(Tenant $tenant, CarbonImmutable $today): void
    {
        $ends = $tenant->subscription_ends_at?->toImmutable()->startOfDay();

        if ($ends === null || $ends->greaterThanOrEqualTo($today)) {
            return;
        }

        $desired = $ends->addMonthsNoOverflow(3);
        $current = $tenant->grace_ends_at?->toImmutable()->startOfDay();

        if ($current !== null && $current->greaterThanOrEqualTo($desired)) {
            return;
        }

        $tenant->forceFill([
            'grace_ends_at' => $desired->toDateString(),
        ])->save();
    }

    private function issueIfDue(Tenant $tenant, CarbonImmutable $today): bool
    {
        $ends = $tenant->subscription_ends_at?->toImmutable()->startOfDay();

        if ($ends === null) {
            return false;
        }

        if ($ends->lessThan($today) || $ends->greaterThan($today->addDays(7))) {
            return false;
        }

        try {
            $this->issuer->issue($tenant->fresh() ?? $tenant);
        } catch (ValidationException) {
            return false;
        }

        return true;
    }

    private function remind(Tenant $tenant, CarbonImmutable $today): int
    {
        $ends = $tenant->subscription_ends_at?->toImmutable()->startOfDay();
        $grace = $tenant->grace_ends_at?->toImmutable()->startOfDay();

        if ($ends === null || $grace === null || $ends->greaterThanOrEqualTo($today) || $grace->lessThan($today)) {
            return 0;
        }

        $sent = 0;

        if ($today->equalTo($ends->addDay())) {
            $sent += $this->send($tenant, 'grace_started', $today, 'Langganan masuk masa tenggang');
        }

        foreach ([30 => 'grace_h30', 14 => 'grace_h14', 7 => 'grace_h7', 1 => 'grace_h1'] as $days => $kind) {
            if ($today->equalTo($grace->subDays($days))) {
                $sent += $this->send($tenant, $kind, $today, 'Pengingat masa tenggang');
            }
        }

        return $sent;
    }

    private function send(Tenant $tenant, string $kind, CarbonImmutable $today, string $subject): int
    {
        $exists = SubscriptionReminder::query()
            ->where('tenant_id', $tenant->id)
            ->where('kind', $kind)
            ->whereDate('sent_on', $today->toDateString())
            ->exists();

        if ($exists) {
            return 0;
        }

        SubscriptionReminder::query()->create([
            'tenant_id' => $tenant->id,
            'kind' => $kind,
            'sent_on' => $today->toDateString(),
        ]);

        $admin = $tenant->primaryAdmin();

        if ($admin !== null && filled($admin->email)) {
            $admin->notify(new SubscriptionReminderNotification($tenant->id, $subject));
        }

        return 1;
    }
}
