<?php

use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        TenantContext::forget();
        setPermissionsTeamId(null);
    })
    ->in('Feature');
