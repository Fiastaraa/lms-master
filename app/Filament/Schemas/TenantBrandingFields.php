<?php

namespace App\Filament\Schemas;

use App\Rules\HexColor;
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
                ->disk((string) config('lms.uploads.logo_disk'))
                ->directory((string) config('lms.uploads.logo_directory'))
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
