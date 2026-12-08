<?php

use App\Models\Tenant;
use App\Models\User;
use App\Rules\Username;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

it('accepts lowercase student usernames and rejects anything else', function (string $username, bool $valid) {
    $result = Validator::make(
        ['username' => $username],
        ['username' => [new Username]],
    );

    expect($result->passes())->toBe($valid);
})->with([
    'dotted' => ['budi.s', true],
    'underscore and digits' => ['siswa_012', true],
    'minimum length' => ['a.b', true],
    'maximum length' => [str_repeat('a', 30), true],
    'uppercase' => ['Budi.S', false],
    'hyphen' => ['budi-s', false],
    'space' => ['budi s', false],
    'too short' => ['ab', false],
    'too long' => [str_repeat('a', 31), false],
    'at sign' => ['budi@s', false],
]);

it('stores a mixed-case username as lowercase when the normalized value is valid', function () {
    $tenant = Tenant::factory()->create();

    $user = User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'Budi.S',
    ]);

    expect($user->username)->toBe('budi.s');
});

it('refuses to store a username outside the pattern', function () {
    $tenant = Tenant::factory()->create();

    expect(fn () => User::factory()->student()->create([
        'tenant_id' => $tenant->id,
        'username' => 'budi-s',
    ]))->toThrow(ValidationException::class);
});

it('normalizes login identifiers to lowercase', function () {
    expect(Username::normalizeLogin('  Budi.S '))->toBe('budi.s')
        ->and(Username::normalizeLogin(' Guru@Ktn.TEST '))->toBe('guru@ktn.test');
});
