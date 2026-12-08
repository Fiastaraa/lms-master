<?php

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

uses(TestCase::class);

it('drains the database queue from cron without a resident worker', function () {
    Artisan::call('schedule:list');

    $output = Artisan::output();

    expect($output)->toContain('queue:work')
        ->and($output)->toContain('--stop-when-empty')
        ->and($output)->toContain('--max-time=50')
        ->and($output)->toContain('* * * * *');
});
