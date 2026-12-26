<?php

use App\Auth\LoginMessages;
use App\Filament\Auth\Login;
use App\Models\User;
use Livewire\Livewire;

it('shows the filament login page in Indonesian', function () {
    $this->get('/super/login')
        ->assertOk()
        ->assertSee('Masuk')
        ->assertSee('Username atau email')
        ->assertSee('LMS Master');
});

it('sends guests from the dashboard to the login page', function () {
    $this->get('/super')->assertRedirect('/super/login');
});

it('lets an active super admin open the platform panel', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin, 'super')->get('/super')->assertOk();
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

    $this->assertAuthenticatedAs($admin, 'super');
});

it('blocks inactive super admins and tenant users from the platform panel', function () {
    $inactive = User::factory()->superAdmin()->create(['is_active' => false]);
    $tenantUser = User::factory()->create();

    $this->actingAs($inactive, 'super')->get('/super')->assertForbidden();
    $this->actingAsGuest('super');
    auth()->shouldUse('web');
    $this->actingAs($tenantUser, 'web')->get('/super')->assertRedirect('/super/login');
});

it('rejects an inactive super admin from the login form with a clear message', function () {
    User::factory()->superAdmin()->create([
        'email' => 'owner@lms-master.test',
        'password' => 'password',
        'is_active' => false,
    ]);

    Livewire::test(Login::class)
        ->fillForm([
            'email' => 'owner@lms-master.test',
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasFormErrors(['email' => LoginMessages::INACTIVE_PLATFORM_USER]);

    $this->assertGuest('super');
});

it('does not authenticate a tenant user on the platform login', function () {
    $tenantUser = User::factory()->create([
        'email' => 'guru@ktn.test',
        'password' => 'password',
    ]);

    Livewire::test(Login::class)
        ->fillForm([
            'email' => 'guru@ktn.test',
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasFormErrors(['email' => LoginMessages::INVALID]);

    $this->assertGuest('super');
    expect($tenantUser->exists)->toBeTrue();
});

it('rate limits platform login attempts', function () {
    User::factory()->superAdmin()->create([
        'email' => 'owner@lms-master.test',
        'password' => 'password',
    ]);

    $component = Livewire::test(Login::class);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $component->fillForm([
            'email' => 'owner@lms-master.test',
            'password' => 'salah',
        ])->call('authenticate')
            ->assertHasFormErrors(['email' => LoginMessages::INVALID]);
    }

    $component->fillForm([
        'email' => 'owner@lms-master.test',
        'password' => 'password',
    ])->call('authenticate')
        ->assertHasFormErrors(['email'])
        ->assertSee('Terlalu banyak percobaan masuk');

    $this->assertGuest('super');
});
