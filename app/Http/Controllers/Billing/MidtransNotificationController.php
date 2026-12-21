<?php

namespace App\Http\Controllers\Billing;

use App\Billing\InvalidMidtransSignature;
use App\Billing\MidtransNotificationHandler;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

class MidtransNotificationController extends Controller
{
    public function __invoke(Request $request, MidtransNotificationHandler $handler): Response
    {
        $key = 'midtrans-notification:'.($request->ip() ?? '0.0.0.0');
        $limit = max(1, (int) config('midtrans.notification_per_minute', 60));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return response('Terlalu banyak notifikasi.', 429);
        }

        RateLimiter::hit($key, 60);

        try {
            $handler->handle($request->all());
        } catch (InvalidMidtransSignature) {
            return response('Signature tidak valid.', 403);
        }

        return response('OK', 200);
    }
}
