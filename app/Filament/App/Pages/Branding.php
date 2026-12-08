<?php

namespace App\Filament\App\Pages;

use App\Filament\Schemas\TenantBrandingFields;
use App\Filament\Support\ChecksPermissions;
use App\Filament\Support\FormValidation;
use App\Models\Tenant;
use App\Tenancy\TenantLogo;
use Filament\Facades\Filament;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class Branding extends Page implements HasForms
{
    use ChecksPermissions;
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-swatch';

    protected static ?string $navigationLabel = 'Pengaturan';

    protected static ?string $title = 'Branding';

    protected static ?string $slug = 'branding';

    protected static ?int $navigationSort = 20;

    protected static string $view = 'filament.app.pages.form';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return static::allows('tenant.branding.update');
    }

    public function mount(): void
    {
        $tenant = $this->tenant();

        $this->form->fill([
            'logo_path' => $tenant->logo_path,
            'primary_color' => $tenant->primary_color,
            'secondary_color' => $tenant->secondary_color,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema(TenantBrandingFields::make())
            ->statePath('data')
            ->model($this->tenant());
    }

    public function save(): void
    {
        FormValidation::pass(function (): void {
            $data = $this->form->getState();
            $tenant = $this->tenant();

            $tenant->update([
                'logo_path' => TenantLogo::ownedPath($tenant, $data['logo_path'] ?? null),
                'primary_color' => $data['primary_color'] ?? null,
                'secondary_color' => $data['secondary_color'] ?? null,
            ]);
        });

        Notification::make()
            ->title('Branding disimpan.')
            ->success()
            ->send();
    }

    protected function tenant(): Tenant
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Tenant) {
            abort(404);
        }

        return $tenant;
    }
}
