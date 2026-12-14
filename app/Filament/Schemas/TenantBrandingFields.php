<?php

namespace App\Filament\Schemas;

use App\Models\Tenant;
use App\Rules\HexColor;
use App\Tenancy\TenantLogo;
use Filament\Facades\Filament;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Get;
use Illuminate\Contracts\View\View;

class TenantBrandingFields
{
    /**
     * @return list<Component>
     */
    public static function make(): array
    {
        return [
            FileUpload::make('logo_path')
                ->label('Logo')
                ->disk(TenantLogo::disk())
                ->directory(function (?Tenant $record = null): string {
                    if ($record instanceof Tenant && $record->exists) {
                        return TenantLogo::directory($record);
                    }

                    $tenant = Filament::getTenant();

                    if ($tenant instanceof Tenant && $tenant->exists) {
                        return TenantLogo::directory($tenant);
                    }

                    return TenantLogo::pendingDirectory();
                })
                ->visibility('public')
                ->image()
                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                ->maxSize((int) config('lms.uploads.logo_max_kb'))
                ->helperText('PNG, JPEG, atau WebP. Maksimal 2 MB. File disimpan di disk public hosting.'),
            ColorPicker::make('primary_color')
                ->label('Warna utama')
                ->live(onBlur: true)
                ->rule(new HexColor)
                ->helperText('Dipakai di panel dan halaman siswa (otomatis memakai warna default jika kontras terlalu rendah).'),
            ColorPicker::make('secondary_color')
                ->label('Warna sekunder')
                ->live(onBlur: true)
                ->rule(new HexColor)
                ->helperText('Dipakai sebagai aksen header, gradien banner, dan badge.'),
            Placeholder::make('branding_preview')
                ->label('Pratinjau Halaman Siswa')
                ->content(function (Get $get, ?Tenant $record = null): View {
                    $tenant = $record instanceof Tenant ? $record : Filament::getTenant();
                    $tenantName = $tenant instanceof Tenant ? $tenant->name : (string) ($get('name') ?: config('app.name', 'LMS Master'));

                    return view('filament.app.components.branding-preview', [
                        'tenantName' => $tenantName,
                        'logoUrl' => $tenant instanceof Tenant ? $tenant->logoUrl() : null,
                        'rawPrimary' => $get('primary_color'),
                        'rawSecondary' => $get('secondary_color'),
                    ]);
                }),
        ];
    }
}
