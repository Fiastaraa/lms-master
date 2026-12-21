<?php

namespace App\Billing;

final class MidtransGateway
{
    public function enabled(): bool
    {
        return filled(config('midtrans.server_key')) && filled(config('midtrans.client_key'));
    }

    public function clientKey(): string
    {
        return (string) config('midtrans.client_key');
    }

    public function snapScriptUrl(): string
    {
        return (bool) config('midtrans.is_production')
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js';
    }
}
