<?php

namespace App\Filament\Schemas;

use App\Models\Tenant;
use App\Rules\HexColor;
use App\Tenancy\TenantLogo;
use Filament\Facades\Filament;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;

class TenantBrandingFields
{
    /**
     * @return list<ColorPicker|FileUpload>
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
                ->rule(new HexColor)
                ->helperText('Dipakai di panel. Halaman siswa menyusul.'),
            ColorPicker::make('secondary_color')
                ->label('Warna sekunder')
                ->rule(new HexColor),
        ];
    }
}
