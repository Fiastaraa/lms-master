<?php

namespace App\Console\Commands;

use App\Billing\SubscriptionCycle;
use Illuminate\Console\Command;

class RunBillingCycle extends Command
{
    protected $signature = 'billing:cycle';

    protected $description = 'Buat invoice H-7, pertahankan masa tenggang, dan kirim pengingat langganan.';

    public function handle(SubscriptionCycle $cycle): int
    {
        $this->info($cycle->run());

        return self::SUCCESS;
    }
}
