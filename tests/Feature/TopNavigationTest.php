<?php

use App\Authorization\RoleName;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantLogo;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
    ]);
});

it('enables top navigation on the tenant and super panels', function () {
    expect(Filament::getPanel('app')->hasTopNavigation())->toBeTrue()
        ->and(Filament::getPanel('super')->hasTopNavigation())->toBeTrue();
});

it('renders tenant navigation, brand, search, and the user menu in the top bar', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create([
        'name' => 'Bimbel KTN',
        'slug' => 'bimbel-ktn',
        'primary_color' => '#123456',
        'secondary_color' => '#654321',
    ]);
    $logo = TenantLogo::directory($tenant).'/logo.png';
    Storage::disk('public')->put($logo, 'logo');
    $tenant->update(['logo_path' => $logo]);

    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Admin KTN',
        'email' => 'admin-topnav@ktn.test',
        'password' => 'password',
    ]);
    $admin->assignTenantRole(RoleName::AdminTenant);

    $html = $this->actingAs($admin)
        ->get('/bimbel-ktn/admin')
        ->assertOk()
        ->getContent();

    $topbar = topbarMarkup($html);
    $sidebar = sidebarMarkup($html);

    expect($html)->toContain('fi-topbar-with-navigation')
        ->and($html)->toContain('lg:-translate-x-full')
        ->and($html)->toContain('fi-topbar-open-sidebar-btn')
        ->and($html)->toContain('closeSidebarOnMobile')
        ->and($html)->toContain('100vw - 3rem')
        ->and($html)->toContain('#123456')
        ->and($html)->toContain('#654321')
        ->and($topbar)->toContain('Bimbel KTN')
        ->and($topbar)->toContain($logo)
        ->and($topbar)->toContain('fi-global-search')
        ->and($topbar)->toContain('fi-user-menu')
        ->and($sidebar)->toContain('Bimbel KTN');

    foreach (navigationLabelsFor('app', $tenant, $admin) as $label) {
        expect($topbar)->toContain($label)
            ->and($sidebar)->toContain($label);
    }
});

it('renders super admin navigation in the top bar', function () {
    $admin = User::factory()->superAdmin()->create();

    $html = $this->actingAs($admin, 'super')
        ->get('/super')
        ->assertOk()
        ->getContent();

    $topbar = topbarMarkup($html);
    $sidebar = sidebarMarkup($html);

    expect($html)->toContain('fi-topbar-with-navigation')
        ->and($html)->toContain('lg:-translate-x-full')
        ->and($html)->toContain('fi-topbar-open-sidebar-btn')
        ->and($html)->toContain('closeSidebarOnMobile')
        ->and($topbar)->toContain('LMS Master')
        ->and($topbar)->not->toContain('fi-global-search')
        ->and($topbar)->toContain('fi-user-menu');

    foreach (navigationLabelsFor('super', null, $admin) as $label) {
        expect($topbar)->toContain($label)
            ->and($sidebar)->toContain($label);
    }
});

function topbarMarkup(string $html): string
{
    $body = strpos($html, '<body');
    $html = $body === false ? $html : substr($html, $body);
    $start = strpos($html, 'fi-topbar-with-navigation');
    $end = strpos($html, '<main');

    expect($start)->not->toBeFalse()
        ->and($end)->not->toBeFalse()
        ->and($start)->toBeLessThan($end);

    return substr($html, (int) $start, (int) $end - (int) $start);
}

function sidebarMarkup(string $html): string
{
    $start = strpos($html, 'fi-main-sidebar');

    expect($start)->not->toBeFalse();

    return substr($html, (int) $start);
}

/**
 * @return list<string>
 */
function navigationLabelsFor(string $panel, ?Tenant $tenant, User $user): array
{
    setPermissionsTeamId($tenant?->id ?? 0);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');
    Filament::setCurrentPanel(Filament::getPanel($panel));

    if ($tenant instanceof Tenant) {
        Filament::setTenant($tenant);
    }

    return collect(filament()->getNavigation())
        ->flatMap(function ($group): array {
            $labels = collect($group->getItems())
                ->map(fn ($item): string => (string) $item->getLabel())
                ->all();

            if (filled($group->getLabel())) {
                array_unshift($labels, (string) $group->getLabel());
            }

            return $labels;
        })
        ->filter(fn (string $label): bool => $label !== '')
        ->values()
        ->all();
}
