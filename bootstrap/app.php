<?php

use App\Http\Middleware\SetTenantContext;
use App\Http\Middleware\UseAuthGuard;
use App\Materials\PhpUploadLimit;
use App\Models\Tenant;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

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

        $schedule->command('subscription:cycle')
            ->dailyAt('01:00')
            ->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            'midtrans/notification',
        ]);

        $middleware->web(prepend: [
            UseAuthGuard::class.':web',
        ]);

        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            SetTenantContext::class,
        );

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
        $exceptions->render(function (PostTooLargeException $exception, Request $request) {
            $message = PhpUploadLimit::rejectedMessage();

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 413);
            }

            return response($message, 413);
        });
    })->create();
