<?php

namespace App\Filament\Routing;

use App\Filament\Auth\LogoutController;
use Illuminate\Support\Facades\Route;

/**
 * Filament logout bawaan memanggil session()->invalidate(), yang ikut
 * mengeluarkan panel lain. Ganti ke controller yang hanya logout guard panel itu.
 */
class ReplaceFilamentLogoutRoutes
{
    public static function apply(): void
    {
        foreach (['super', 'app'] as $panelId) {
            $route = Route::getRoutes()->getByName('filament.'.$panelId.'.auth.logout');

            if ($route === null) {
                continue;
            }

            $route->setAction(array_merge($route->getAction(), [
                'uses' => LogoutController::class,
                'controller' => LogoutController::class,
            ]));
        }
    }
}
