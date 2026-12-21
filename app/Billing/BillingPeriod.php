<?php

namespace App\Billing;

use Illuminate\Support\Carbon;

/**
 * Periode tagihan yang sudah dibekukan pada invoice.
 *
 * Awal periode selalu hari setelah subscription_ends_at saat invoice terbit,
 * supaya menjalankan scheduler berkali-kali tidak menggeser periode.
 */
final class BillingPeriod
{
    public function __construct(
        public readonly Carbon $start,
        public readonly Carbon $end,
        public readonly Carbon $due,
    ) {}
}
