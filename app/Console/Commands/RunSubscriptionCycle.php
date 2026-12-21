<?php

namespace App\Console\Commands;

use App\Billing\SubscriptionCycle;
use Illuminate\Console\Command;

class RunSubscriptionCycle extends Command
{
    protected $signature = 'subscription:cycle';

    protected $description = 'Terbitkan invoice H-7, pertahankan masa tenggang, dan kirim pengingat langganan';

    public function handle(SubscriptionCycle $cycle): int
    {
        $result = $cycle->run();

        $this->info('Invoice terbit: '.$result['issued'].'. Pengingat: '.$result['reminded'].'.');

        return self::SUCCESS;
    }
}
