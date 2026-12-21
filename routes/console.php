<?php

use Illuminate\Support\Facades\Schedule;

// Antrian database tetap di bootstrap/app.php: `queue:work --stop-when-empty`.
// Cron cPanel cukup memanggil `php artisan schedule:run` (tanpa worker tetap).
Schedule::command('billing:cycle')
    ->daily()
    ->withoutOverlapping();
