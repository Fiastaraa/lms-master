<?php

namespace App\Providers;

use App\Billing\MidtransSnapTokenClient;
use App\Billing\SnapTokenClient;
use App\Filament\App\Resources\CourseResource\RelationManagers\MaterialsRelationManager;
use App\Filament\App\Resources\CourseResource\RelationManagers\QuizzesRelationManager;
use App\Filament\Auth\LoginResponse;
use App\Filament\Routing\ReplaceFilamentLogoutRoutes;
use App\Filament\Routing\RewriteAppPanelPaths;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\User;
use App\Policies\CoursePolicy;
use App\Policies\EnrollmentPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\MaterialPolicy;
use App\Policies\MentorAssignmentPolicy;
use App\Policies\ModulePolicy;
use App\Policies\QuizPolicy;
use App\Policies\UserPolicy;
use App\Tenancy\IsolateQueuedJobs;
use Filament\Http\Responses\Auth\Contracts\LoginResponse as LoginResponseContract;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SnapTokenClient::class, MidtransSnapTokenClient::class);
        $this->app->bind(LoginResponseContract::class, LoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(MentorAssignment::class, MentorAssignmentPolicy::class);
        Gate::policy(Course::class, CoursePolicy::class);
        Gate::policy(Module::class, ModulePolicy::class);
        Gate::policy(Enrollment::class, EnrollmentPolicy::class);
        Gate::policy(Material::class, MaterialPolicy::class);
        Gate::policy(Quiz::class, QuizPolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        (new IsolateQueuedJobs)->register();

        // Halaman materi dan kuis menaruh relation manager sebagai komponen Livewire terpisah.
        // Nama itu tidak ikut daftar relasi CourseResource, jadi /livewire/update tidak menemukannya.
        Livewire::component(
            'app.filament.app.resources.course-resource.relation-managers.materials-relation-manager',
            MaterialsRelationManager::class,
        );
        Livewire::component(
            'app.filament.app.resources.course-resource.relation-managers.quizzes-relation-manager',
            QuizzesRelationManager::class,
        );

        $this->app->booted(function (): void {
            RewriteAppPanelPaths::apply();
            ReplaceFilamentLogoutRoutes::apply();
        });
    }
}
