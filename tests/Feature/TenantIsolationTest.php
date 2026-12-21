<?php

use App\Auth\LoginRateLimiter;
use App\Authorization\RoleName;
use App\Filament\App\Pages\Profile;
use App\Filament\App\Resources\CourseResource;
use App\Filament\App\Resources\InvoiceResource;
use App\Filament\App\Resources\UserResource;
use App\Filament\App\Resources\UserResource\Pages\CreateUser;
use App\Filament\App\Resources\UserResource\Pages\EditUser;
use App\Filament\App\Resources\UserResource\Pages\ListUsers;
use App\Models\AttemptAnswer;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Course;
use App\Models\CourseTeacher;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\MaterialCompletion;
use App\Models\MentorAssignment;
use App\Models\Module;
use App\Models\Option;
use App\Models\Payment;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use App\Tenancy\TenantLogo;
use App\Tenancy\TenantMismatchException;
use App\Tenancy\TenantQuery;
use App\Users\TenantUserManager;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * @return array<string, class-string<Model>>
 */
function tenantOwnedModels(): array
{
    $models = [];

    foreach (glob(dirname(__DIR__, 2).'/app/Models/*.php') ?: [] as $file) {
        $class = 'App\\Models\\'.basename($file, '.php');

        if (! class_exists($class)) {
            continue;
        }

        if (in_array(BelongsToTenant::class, class_uses_recursive($class), true)) {
            $models[class_basename($class)] = $class;
        }
    }

    return $models;
}

/**
 * @return array<string, class-string<resource>>
 */
function tenantPanelResources(): array
{
    $resources = [];

    foreach (glob(dirname(__DIR__, 2).'/app/Filament/App/Resources/*Resource.php') ?: [] as $file) {
        $class = 'App\\Filament\\App\\Resources\\'.basename($file, '.php');

        if (! is_subclass_of($class, Resource::class)) {
            continue;
        }

        $model = $class::getModel();

        if (is_string($model) && in_array(BelongsToTenant::class, class_uses_recursive($model), true)) {
            $resources[class_basename($class)] = $class;
        }
    }

    return $resources;
}

/**
 * @param  class-string<Model>  $model
 */
function makeTenantRecord(string $model, Tenant $tenant): Model
{
    if (! in_array(HasFactory::class, class_uses_recursive($model), true)) {
        throw new RuntimeException($model.' memakai BelongsToTenant tetapi belum punya factory. Tes isolasi tidak bisa membuat barisnya.');
    }

    $factory = $model::factory();

    if (method_exists($factory, 'forTenant')) {
        return $model::factory()->forTenant($tenant)->create();
    }

    return $model::factory()->create(['tenant_id' => $tenant->id]);
}

dataset('tenant-owned-models', function () {
    $models = tenantOwnedModels();

    if ($models === []) {
        throw new RuntimeException('Tidak ada model BelongsToTenant.');
    }

    return $models;
});

dataset('tenant-panel-resources', function () {
    $resources = tenantPanelResources();

    if ($resources === []) {
        throw new RuntimeException('Tidak ada resource Filament ber-tenant.');
    }

    return $resources;
});

it('discovers the tenant models and resources that exist today', function () {
    expect(array_values(tenantOwnedModels()))->toContain(
        User::class,
        MentorAssignment::class,
        Course::class,
        CourseTeacher::class,
        Module::class,
        Material::class,
        MaterialCompletion::class,
        Enrollment::class,
        Quiz::class,
        Question::class,
        Option::class,
        QuizAttempt::class,
        AttemptAnswer::class,
        Invoice::class,
        Payment::class,
    )->and(array_values(tenantPanelResources()))->toContain(UserResource::class, CourseResource::class, InvoiceResource::class);
});

it('keeps tenant scope bypasses inside TenantQuery', function () {
    $hits = [];
    $allowed = realpath(app_path('Tenancy/TenantQuery.php'));

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));

    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $path = $file->getRealPath();

        if ($path === false || $path === $allowed) {
            continue;
        }

        $contents = file_get_contents($path);

        if ($contents !== false && (str_contains($contents, 'withoutGlobalScope') || str_contains($contents, 'withoutGlobalScopes'))) {
            $hits[] = $path;
        }
    }

    expect($hits)->toBe([]);
});

it('hides, counts, and refuses writes across tenants for every tenant model', function (string $model) {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $recordA = makeTenantRecord($model, $tenantA);
    $recordB = makeTenantRecord($model, $tenantB);
    $before = $recordB->fresh()->updated_at?->toJSON();
    $key = $recordA->getKeyName();
    $tenantAIds = TenantQuery::forTenant($model, $tenantA->id)
        ->orderBy($key)
        ->pluck($key)
        ->map(fn (mixed $id): int => (int) $id)
        ->all();

    TenantContext::set($tenantA);

    $visibleIds = $model::query()
        ->orderBy($key)
        ->pluck($key)
        ->map(fn (mixed $id): int => (int) $id)
        ->all();

    expect($visibleIds)->toBe($tenantAIds)
        ->and($visibleIds)->toContain((int) $recordA->getKey())
        ->and($visibleIds)->not->toContain((int) $recordB->getKey())
        ->and($model::query()->whereKey($recordA->getKey())->exists())->toBeTrue()
        ->and($model::query()->whereKey($recordB->getKey())->exists())->toBeFalse()
        ->and(TenantQuery::forTenant($model, $tenantB->id)->whereKey($recordB->getKey())->exists())->toBeTrue()
        ->and(TenantQuery::findAny($model, $recordB->getKey()))->not->toBeNull();

    expect($model::query()->whereKey($recordB->getKey())->update([
        'updated_at' => now()->addDay(),
    ]))->toBe(0)
        ->and(TenantQuery::findAny($model, $recordB->getKey())?->updated_at?->toJSON())->toBe($before);

    $model::query()->whereKey($recordA->getKey())->update([
        'tenant_id' => $tenantB->id,
        'updated_at' => now(),
    ]);

    expect((int) TenantQuery::findAny($model, $recordA->getKey())->tenant_id)->toBe($tenantA->id)
        ->and($model::query()->whereKey($recordB->getKey())->delete())->toBe(0)
        ->and(TenantQuery::findAny($model, $recordB->getKey()))->not->toBeNull();

    $foreign = TenantQuery::findAny($model, $recordB->getKey());

    expect(fn () => $foreign->update(['updated_at' => now()->addDay()]))->toThrow(TenantMismatchException::class)
        ->and(fn () => $foreign->delete())->toThrow(TenantMismatchException::class)
        ->and(fn () => makeTenantRecord($model, $tenantB))->toThrow(TenantMismatchException::class)
        ->and(TenantQuery::findAny($model, $recordB->getKey()))->not->toBeNull();
})->with('tenant-owned-models');

it('does not leak mentor relations or aggregates across tenants', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $mentorA = User::factory()->create(['tenant_id' => $tenantA->id, 'name' => 'Mentor A']);
    $studentA = User::factory()->student()->create(['tenant_id' => $tenantA->id, 'name' => 'Siswa A']);
    $mentorB = User::factory()->create(['tenant_id' => $tenantB->id, 'name' => 'Mentor B']);
    $studentB = User::factory()->student()->create(['tenant_id' => $tenantB->id, 'name' => 'Siswa B']);

    MentorAssignment::query()->create([
        'tenant_id' => $tenantA->id,
        'mentor_id' => $mentorA->id,
        'student_id' => $studentA->id,
    ]);
    MentorAssignment::query()->create([
        'tenant_id' => $tenantB->id,
        'mentor_id' => $mentorB->id,
        'student_id' => $studentB->id,
    ]);

    TenantContext::set($tenantA);

    expect(User::query()->count())->toBe(2)
        ->and((int) User::query()->sum('id'))->toBe($mentorA->id + $studentA->id)
        ->and(User::query()->whereHas('mentees')->pluck('id')->all())->toBe([$mentorA->id])
        ->and($mentorA->mentees()->pluck('users.id')->all())->toBe([$studentA->id])
        ->and($mentorA->loadCount('mentees')->mentees_count)->toBe(1)
        ->and($tenantA->users()->count())->toBe(2)
        ->and($tenantB->users()->count())->toBe(0);

    DB::table('mentor_student')->insert([
        'tenant_id' => $tenantB->id,
        'mentor_id' => $mentorA->id,
        'student_id' => $studentB->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    TenantContext::forget();

    expect($mentorA->mentees()->pluck('users.id')->all())->toBe([$studentA->id]);

    expect(fn () => MentorAssignment::query()->create([
        'tenant_id' => $tenantA->id,
        'mentor_id' => $mentorB->id,
        'student_id' => $studentA->id,
    ]))->toThrow(ValidationException::class);

    TenantContext::set($tenantA);

    expect(fn () => MentorAssignment::query()->create([
        'tenant_id' => $tenantB->id,
        'mentor_id' => $mentorB->id,
        'student_id' => $studentB->id,
    ]))->toThrow(TenantMismatchException::class);
});

it('signs in a tenant user and scopes the panel to that tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    User::factory()->create([
        'tenant_id' => $tenantB->id,
        'name' => 'Tersembunyi',
    ]);

    $admin = actingAsTenantUser(RoleName::AdminTenant->value, $tenantA, ['name' => 'Admin A']);

    expect($admin->roleName())->toBe(RoleName::AdminTenant)
        ->and(User::query()->where('name', 'Tersembunyi')->exists())->toBeFalse()
        ->and(auth()->id())->toBe($admin->id)
        ->and(currentTenant()?->is($tenantA))->toBeTrue();
});

it('blocks tenant A from reading or changing tenant B through the panel, urls, and tampered requests', function (string $resource) {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);

    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a', 'name' => 'Tenant A']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b', 'name' => 'Tenant B']);
    $model = $resource::getModel();
    $foreign = makeTenantRecord($model, $tenantB);
    $marker = 'Data Asing Isolasi';

    if (in_array('name', $foreign->getFillable(), true)) {
        $foreign->forceFill(['name' => $marker])->saveQuietly();
    }

    if ($foreign instanceof User) {
        $foreign->assignTenantRole(RoleName::Guru);
    }

    $admin = actingAsTenantUser(RoleName::AdminTenant, $tenantA);
    $slug = $resource::getSlug();
    $pages = $resource::getPages();

    $this->get('/tenant-b/admin/'.$slug)
        ->assertForbidden()
        ->assertDontSee($marker);

    $own = $this->get('/tenant-a/admin/'.$slug);
    expect($own->status())->toBeIn([200, 403]);
    $own->assertDontSee($marker);

    if (isset($pages['edit'])) {
        $this->get('/tenant-a/admin/'.$slug.'/'.$foreign->getRouteKey().'/edit')->assertNotFound();
        $this->get('/tenant-b/admin/'.$slug.'/'.$foreign->getRouteKey().'/edit')->assertForbidden();

        expect(fn () => Livewire::test($pages['edit']->getPage(), [
            'record' => $foreign->getRouteKey(),
        ]))->toThrow(ModelNotFoundException::class);
    }

    if (isset($pages['index'])) {
        try {
            Livewire::test($pages['index']->getPage())->callTableAction('delete', $foreign);
        } catch (Throwable $exception) {
            expect($exception)->not->toBeNull();
        }
    }

    expect(TenantQuery::findAny($model, $foreign->getKey()))->not->toBeNull();

    if ($foreign instanceof User) {
        expect($admin->can('view', $foreign))->toBeFalse()
            ->and($admin->can('update', $foreign))->toBeFalse()
            ->and($admin->can('delete', $foreign))->toBeFalse();

        expect(fn () => app(TenantUserManager::class)->update($admin, $foreign, [
            'name' => 'Disusupi',
            'role' => RoleName::Guru->value,
            'email' => 'disusupi@tenant-b.test',
            'username' => null,
        ]))->toThrow(ValidationException::class);

        expect(fn () => app(TenantUserManager::class)->resetPassword($admin, $foreign, 'password-curian', false))
            ->toThrow(ValidationException::class);

        expect($foreign->fresh()->name)->toBe($marker)
            ->and(Hash::check('password', $foreign->fresh()->password))->toBeTrue();
    }
})->with('tenant-panel-resources');

it('ignores a tampered tenant id when an admin creates or edits a user', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
    $student = User::factory()->student()->create([
        'tenant_id' => $tenantA->id,
        'name' => 'Budi Santoso',
        'username' => 'budi.s',
    ]);

    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
    $student->assignTenantRole(RoleName::Siswa);

    $admin = actingAsTenantUser(RoleName::AdminTenant, $tenantA);

    Livewire::test(CreateUser::class)
        ->fillForm([
            'account_kind' => 'siswa',
            'role' => RoleName::Siswa->value,
            'name' => 'Siti Aminah',
            'username' => 'siti.a',
            'email' => null,
            'is_active' => true,
            'password_mode' => 'set',
            'password' => 'password-awal',
            'password_confirmation' => 'password-awal',
            'mentor_ids' => [],
            'tenant_id' => $tenantB->id,
        ])
        ->set('data.tenant_id', $tenantB->id)
        ->call('create')
        ->assertHasNoFormErrors();

    $created = TenantQuery::forTenant(User::class, $tenantA->id)->where('username', 'siti.a')->first();

    expect($created)->not->toBeNull()
        ->and($created->tenant_id)->toBe($tenantA->id)
        ->and(TenantQuery::forTenant(User::class, $tenantB->id)->where('username', 'siti.a')->exists())->toBeFalse();

    Livewire::test(EditUser::class, ['record' => $student->getKey()])
        ->fillForm([
            'account_kind' => 'siswa',
            'role' => RoleName::Siswa->value,
            'name' => 'Budi Diubah',
            'username' => 'budi.s',
            'email' => null,
            'is_active' => true,
            'tenant_id' => $tenantB->id,
        ])
        ->set('data.tenant_id', $tenantB->id)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($student->fresh()->name)->toBe('Budi Diubah')
        ->and($student->fresh()->tenant_id)->toBe($tenantA->id);

    Livewire::test(Profile::class)
        ->fillForm([
            'name' => 'Admin Diubah',
            'email' => $admin->email,
            'tenant_id' => $tenantB->id,
        ])
        ->set('data.tenant_id', $tenantB->id)
        ->call('save')
        ->assertHasNoFormErrors();

    expect($admin->fresh()->name)->toBe('Admin Diubah')
        ->and($admin->fresh()->tenant_id)->toBe($tenantA->id);

    auth()->logout();
    app()->forgetInstance('redirect');

    $this->from(route('tenant.login', $tenantB))
        ->post(route('tenant.login.store', $tenantB), [
            'login' => $admin->email,
            'password' => 'password',
        ])->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('does not let one tenant read another tenant home or keep their session data on that url', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a', 'name' => 'Tenant A']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b', 'name' => 'Tenant B']);
    User::factory()->create([
        'tenant_id' => $tenantB->id,
        'name' => 'Data Asing Isolasi',
        'email' => 'asing@tenant-b.test',
    ]);
    $admin = actingAsTenantUser(RoleName::AdminTenant, $tenantA, ['name' => 'Admin A']);

    $this->get(route('tenant.home', $tenantB))
        ->assertForbidden()
        ->assertDontSee('Data Asing Isolasi');

    $this->get('/tenant-b/admin/users')
        ->assertForbidden()
        ->assertDontSee('Data Asing Isolasi');

    $this->assertAuthenticatedAs($admin);

    $this->get('/tenant-a/admin/users')
        ->assertOk()
        ->assertDontSee('Data Asing Isolasi');
});

it('rejects another tenants logo path and does not delete that file', function () {
    Storage::fake('public');

    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
    $foreignLogo = TenantLogo::directory($tenantB).'/rahasia.png';
    $owned = TenantLogo::directory($tenantA).'/milik.png';
    Storage::disk('public')->put($foreignLogo, 'secret');
    Storage::disk('public')->put($owned, 'mine');

    actingAsTenantUser(RoleName::AdminTenant, $tenantA);

    expect(fn () => $tenantA->update(['logo_path' => $foreignLogo]))->toThrow(ValidationException::class)
        ->and(fn () => $tenantA->update(['logo_path' => '../.env']))->toThrow(ValidationException::class)
        ->and(fn () => $tenantB->update(['name' => 'Disusupi']))->toThrow(TenantMismatchException::class)
        ->and($tenantA->fresh()->logo_path)->toBeNull()
        ->and($tenantB->fresh()->name)->not->toBe('Disusupi');

    $tenantA->update(['logo_path' => $owned]);

    expect($tenantA->fresh()->logo_path)->toBe($owned);

    $pending = TenantLogo::pendingDirectory().'/baru.png';
    Storage::disk('public')->put($pending, 'png');
    $created = Tenant::factory()->create(['logo_path' => $pending]);

    expect($created->logo_path)->toBe(TenantLogo::directory($created).'/baru.png');
    Storage::disk('public')->assertExists($created->logo_path);
    Storage::disk('public')->assertMissing($pending);

    $dropped = Tenant::factory()->create(['logo_path' => 'tenant-logos/bersama.png']);
    expect($dropped->logo_path)->toBeNull();

    $tenantA->forceFill(['logo_path' => $foreignLogo])->saveQuietly();
    $tenantA->delete();

    Storage::disk('public')->assertExists($foreignLogo);
});

it('keeps login throttles and queued jobs from crossing tenants', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
    $limiter = app(LoginRateLimiter::class);
    $keyA = $limiter->key($tenantA->id, 'budi', '203.0.113.10');
    $keyB = $limiter->key($tenantB->id, 'budi', '203.0.113.10');

    foreach (range(1, 5) as $ignored) {
        $limiter->hit($keyA);
    }

    expect($keyA)->not->toBe($keyB)
        ->and($limiter->tooManyAttempts($keyA))->toBeTrue()
        ->and($limiter->tooManyAttempts($keyB))->toBeFalse();

    TenantContext::set($tenantA);
    setPermissionsTeamId($tenantA->id);
    Cache::put('tenant-job-context', 'pending');

    dispatch(function () use ($tenantB) {
        Cache::put('tenant-job-context', TenantContext::id() === null ? 'null' : (string) TenantContext::id());
        Cache::put('tenant-job-team', getPermissionsTeamId() === null ? 'null' : (string) getPermissionsTeamId());
        TenantContext::set($tenantB);
        setPermissionsTeamId($tenantB->id);
    });

    expect(Cache::get('tenant-job-context'))->toBe('null')
        ->and(Cache::get('tenant-job-team'))->toBe('null')
        ->and(currentTenant()?->is($tenantA))->toBeTrue()
        ->and(getPermissionsTeamId())->toBe($tenantA->id);
});

it('forgets the tenant context after the request', function () {
    $tenant = Tenant::factory()->create(['slug' => 'bimbel-ktn']);
    TenantContext::set($tenant);

    $this->get('/bimbel-ktn/login')->assertOk();

    expect(currentTenant())->toBeNull();
});

it('shows a foreign user only inside their own list', function () {
    $tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
    $tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
    $foreign = User::factory()->student()->create([
        'tenant_id' => $tenantB->id,
        'name' => 'Siswa Asing',
        'username' => 'asing.s',
    ]);
    $foreign->assignTenantRole(RoleName::Siswa);
    actingAsTenantUser(RoleName::AdminTenant, $tenantA);

    Livewire::test(ListUsers::class)->assertCanNotSeeTableRecords([$foreign]);
});
