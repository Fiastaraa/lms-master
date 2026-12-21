<?php

namespace App\Billing;

use Midtrans\Config;
use Midtrans\Snap;

final class MidtransSnapTokenClient implements SnapTokenClient
{
    public function token(array $params): string
    {
        Config::$serverKey = (string) config('midtrans.server_key');
        Config::$isProduction = (bool) config('midtrans.is_production');
        Config::$isSanitized = (bool) config('midtrans.is_sanitized');
        Config::$is3ds = (bool) config('midtrans.is_3ds');

        return Snap::getSnapToken($params);
    }
}
