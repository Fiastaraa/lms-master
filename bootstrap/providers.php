<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AppPanelProvider;
use App\Providers\Filament\SuperPanelProvider;

return [
    AppServiceProvider::class,
    SuperPanelProvider::class,
    AppPanelProvider::class,
];
