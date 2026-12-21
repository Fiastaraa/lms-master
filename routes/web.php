<?php

use App\Http\Controllers\Auth\TenantHomeController;
use App\Http\Controllers\Auth\TenantLoginController;
use App\Http\Controllers\Auth\TenantPasswordResetController;
use App\Http\Controllers\Billing\MidtransNotificationController;
use App\Http\Controllers\Billing\SnapCheckoutController;
use App\Http\Controllers\MaterialFileController;
use App\Http\Controllers\PreviewGalleryController;
use App\Http\Controllers\StudentCourseController;
use App\Http\Controllers\StudentQuizController;
use App\Http\Middleware\EnsureTenantMember;
use App\Http\Middleware\SetPermissionTeam;
use App\Http\Middleware\SetTenantContext;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('midtrans/notification', MidtransNotificationController::class)->name('midtrans.notification');

if (app()->environment('local')) {
    Route::get('/tampilan', [PreviewGalleryController::class, 'index'])->name('preview.tampilan');
    Route::post('/tampilan/masuk', [PreviewGalleryController::class, 'demoLogin'])->name('preview.demo-login');
}

Route::middleware(SetTenantContext::class)
    ->prefix('{tenant}')
    ->where(['tenant' => '(?!admin$|super$|up$|livewire$|storage$)[a-z0-9]+(?:-[a-z0-9]+)*'])
    ->group(function () {
        Route::get('login', [TenantLoginController::class, 'create'])->name('tenant.login');
        Route::post('login', [TenantLoginController::class, 'store'])->name('tenant.login.store');
        Route::get('forgot-password', [TenantPasswordResetController::class, 'create'])->name('tenant.password.request');
        Route::post('forgot-password', [TenantPasswordResetController::class, 'store'])->name('tenant.password.email');
        Route::get('reset-password/{token}', [TenantPasswordResetController::class, 'edit'])->name('tenant.password.reset');
        Route::post('reset-password', [TenantPasswordResetController::class, 'update'])->name('tenant.password.update');

        Route::middleware(['auth', SetPermissionTeam::class, EnsureTenantMember::class])->group(function () {
            Route::get('/', [TenantHomeController::class, 'show'])->name('tenant.home');
            Route::get('courses/{course:slug}', StudentCourseController::class)->name('tenant.courses.show');
            Route::get('courses/{course:slug}/quizzes/{quiz}', StudentQuizController::class)
                ->whereNumber('quiz')
                ->name('tenant.quizzes.show');
            Route::get('materials/{material}', MaterialFileController::class)
                ->whereNumber('material')
                ->name('tenant.materials.show');
            Route::post('logout', [TenantLoginController::class, 'destroy'])->name('tenant.logout');
            Route::get('tagihan/{invoice}/bayar', [SnapCheckoutController::class, 'show'])
                ->whereNumber('invoice')
                ->name('tenant.invoices.pay');
            Route::get('tagihan/{invoice}/hasil/{result}', [SnapCheckoutController::class, 'result'])
                ->whereNumber('invoice')
                ->where('result', 'selesai|menunggu|gagal')
                ->name('tenant.invoices.result');
        });
    });
