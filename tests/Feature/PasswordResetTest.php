<?php

use App\Auth\LoginMessages;
use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Auth\ResetPassword;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

it('uses one reply for every forgot-password case and only emails accounts that can receive it', function () {
    expect(LoginMessages::RESET_SENT)->toBe('Kalau akunmu punya email, link reset sudah dikirim. Kalau tidak, hubungi admin bimbelmu.');

    Notification::fake();
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $blocked = Tenant::factory()->inactive()->create(['slug' => 'bimbel-mati']);
    User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'budi.s',
        'email' => null,
    ]);
    User::factory()->create([
        'tenant_id' => $tenant->id,
        'username' => 'non.aktif',
        'email' => 'nonaktif@ktn.test',
        'is_active' => false,
    ]);
    User::factory()->create([
        'tenant_id' => $blocked->id,
        'email' => 'guru.mati@ktn.test',
    ]);

    foreach ([
        [$tenant, 'Budi.S'],
        [$tenant, 'tidak.ada'],
        [$tenant, 'non.aktif'],
        [$blocked, 'guru.mati@ktn.test'],
    ] as [$target, $login]) {
        $this->from(route('tenant.password.request', $target))
            ->post(route('tenant.password.email', $target), ['login' => $login])
            ->assertRedirect(route('tenant.password.request', $target))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', LoginMessages::RESET_SENT);
    }

    Notification::assertNothingSent();
});

it('emails a reset link when the account has an email, including via username', function () {
    Notification::fake();
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    $staff = User::factory()->create([
        'tenant_id' => $tenant->id,
        'username' => 'guru.satu',
        'email' => 'guru@ktn.test',
        'password' => 'password-lama',
    ]);

    $this->post(route('tenant.password.email', $tenant), [
        'login' => 'Guru.Satu',
    ])->assertSessionHas('status', LoginMessages::RESET_SENT);

    Notification::assertSentTo($staff, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($staff, $tenant) {
        $mail = $notification->toMail($staff);
        $url = $mail->actionUrl;

        expect($url)->toContain('/'.$tenant->slug.'/reset-password/')
            ->and($url)->toContain('email=guru%40ktn.test');

        $this->get($url)->assertOk()->assertSee('Kata sandi baru');

        $this->post(route('tenant.password.update', $tenant), [
            'token' => $notification->token,
            'email' => 'Guru@Ktn.test',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])->assertRedirect(route('tenant.login', $tenant))
            ->assertSessionHas('status', LoginMessages::RESET_OK);

        return true;
    });

    expect(Hash::check('password-baru', $staff->fresh()->password))->toBeTrue();
});

it('does not reveal whether an unknown login exists', function () {
    Notification::fake();
    $tenant = Tenant::factory()->create();

    $this->post(route('tenant.password.email', $tenant), [
        'login' => 'tidak.ada',
    ])->assertSessionHas('status', LoginMessages::RESET_SENT);

    Notification::assertNothingSent();
});

it('keeps reset tokens separate when two tenants share an email', function () {
    Notification::fake();
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
    $userA = User::factory()->create([
        'tenant_id' => $tenantA->id,
        'email' => 'guru@ktn.test',
        'password' => 'password-a',
    ]);
    $userB = User::factory()->create([
        'tenant_id' => $tenantB->id,
        'email' => 'guru@ktn.test',
        'password' => 'password-b',
    ]);

    $this->post(route('tenant.password.email', $tenantA), ['login' => 'guru@ktn.test']);
    $this->post(route('tenant.password.email', $tenantB), ['login' => 'guru@ktn.test']);

    expect(DB::table('password_reset_tokens')->count())->toBe(2)
        ->and($userA->getEmailForPasswordReset())->not->toBe($userB->getEmailForPasswordReset());

    $tokenA = null;
    Notification::assertSentTo($userA, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$tokenA) {
        $tokenA = $notification->token;

        return true;
    });

    $this->post(route('tenant.password.update', $tenantB), [
        'token' => $tokenA,
        'email' => 'guru@ktn.test',
        'password' => 'password-curian',
        'password_confirmation' => 'password-curian',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('password-b', $userB->fresh()->password))->toBeTrue()
        ->and(Hash::check('password-a', $userA->fresh()->password))->toBeTrue();
});

it('resets a super admin password from the platform panel', function () {
    Notification::fake();
    $admin = User::factory()->superAdmin()->create([
        'email' => 'owner@lms-master.test',
        'password' => 'password-lama',
    ]);

    Livewire::test(RequestPasswordReset::class)
        ->fillForm(['email' => 'owner@lms-master.test'])
        ->call('request');

    $token = null;
    Notification::assertSentTo($admin, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    Livewire::test(ResetPassword::class, [
        'email' => 'owner@lms-master.test',
        'token' => $token,
    ])->fillForm([
        'password' => 'password-baru',
        'passwordConfirmation' => 'password-baru',
    ])->call('resetPassword');

    expect(Hash::check('password-baru', $admin->fresh()->password))->toBeTrue();
});
