<?php

use App\Models\Tenant;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        // Shared hosting cannot keep a resident worker. Cron calls schedule:run;
        // the worker exits after the database queue is empty.
        $schedule->command('queue:work --stop-when-empty --max-time=50')
            ->everyMinute()
            ->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(function (Request $request) {
            $tenant = $request->route('tenant');

            if ($tenant instanceof Tenant) {
                return route('tenant.login', $tenant);
            }

            if (is_string($tenant) && $tenant !== '' && ! in_array($tenant, ['admin', 'super', 'up', 'livewire', 'storage'], true)) {
                return route('tenant.login', ['tenant' => $tenant]);
            }

            return '/super/login';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
