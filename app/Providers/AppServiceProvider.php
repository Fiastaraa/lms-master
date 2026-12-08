<?php

namespace App\Providers;

use App\Filament\Routing\RewriteAppPanelPaths;
use App\Models\MentorAssignment;
use App\Models\User;
use App\Policies\MentorAssignmentPolicy;
use App\Policies\UserPolicy;
use App\Tenancy\IsolateQueuedJobs;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(MentorAssignment::class, MentorAssignmentPolicy::class);
        (new IsolateQueuedJobs)->register();

        $this->app->booted(function (): void {
            RewriteAppPanelPaths::apply();
        });
    }
}
