<?php

use App\Models\User;
use Filament\Pages\Auth\Login;
use Livewire\Livewire;

it('shows the filament login page in Indonesian', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('Masuk')
        ->assertSee('LMS Master');
});

it('sends guests from the dashboard to the login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('lets an active super admin open the platform panel', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->get('/admin')->assertOk();
});

it('authenticates a super admin from the login form', function () {
    $admin = User::factory()->superAdmin()->create([
        'email' => 'owner@lms-master.test',
        'password' => 'password',
    ]);

    Livewire::test(Login::class)
        ->fillForm([
            'email' => 'owner@lms-master.test',
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($admin);
});

it('blocks inactive super admins and tenant users from the platform panel', function () {
    $inactive = User::factory()->superAdmin()->create(['is_active' => false]);
    $tenantUser = User::factory()->create();

    $this->actingAs($inactive)->get('/admin')->assertForbidden();
    $this->actingAs($tenantUser)->get('/admin')->assertForbidden();
});
