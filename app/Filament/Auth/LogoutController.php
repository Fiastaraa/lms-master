<?php

namespace App\Filament\Auth;

use App\Auth\PanelSession;
use Filament\Facades\Filament;
use Filament\Http\Responses\Auth\Contracts\LogoutResponse;
use Illuminate\Http\Request;

class LogoutController
{
    public function __invoke(Request $request, PanelSession $session): LogoutResponse
    {
        $session->logout($request, Filament::getAuthGuard());

        return app(LogoutResponse::class);
    }
}
