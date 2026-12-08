<?php

namespace App\Filament\Super\Resources;

use App\Enums\PlanInterval;
use App\Filament\Super\Resources\PlanResource\Pages;
use App\Filament\Support\ChecksPermissions;
use App\Models\Plan;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PlanResource extends Resource
{
    use ChecksPermissions;

    protected static ?string $model = Plan::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Paket';

    protected static ?string $modelLabel = 'paket';

    protected static ?string $pluralModelLabel = 'paket';

    protected static ?string $slug = 'plans';

    protected static ?int $navigationSort = 20;

    public static function canViewAny(): bool
    {
        return static::allows('plan.view');
    }

    public static function canCreate(): bool
    {
        return static::allows('plan.create');
    }

    public static function canEdit(Model $record): bool
    {
        return static::allows('plan.update');
    }

    public static function canDelete(Model $record): bool
    {
        return static::allows('plan.delete');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->label('Nama')
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),
            Forms\Components\Select::make('interval')
                ->label('Interval')
                ->options([
                    PlanInterval::Monthly->value => 'Bulanan',
                    PlanInterval::Yearly->value => 'Tahunan',
                ])
                ->required(),
            Forms\Components\TextInput::make('price_idr')
                ->label('Harga (IDR)')
                ->numeric()
                ->required()
                ->minValue(0)
                ->prefix('Rp'),
            Forms\Components\TextInput::make('yearly_discount_percent')
                ->label('Diskon tahunan (%)')
                ->numeric()
                ->required()
                ->minValue(0)
                ->maxValue(100)
                ->step(0.01),
            Forms\Components\TextInput::make('student_limit')
                ->label('Kuota siswa')
                ->numeric()
                ->required()
                ->integer()
                ->minValue(1),
            Forms\Components\TextInput::make('storage_quota_mb')
                ->label('Kuota storage (MB)')
                ->numeric()
                ->required()
                ->integer()
                ->minValue(1),
            Forms\Components\TextInput::make('max_upload_mb')
                ->label('Batas unggah (MB)')
                ->numeric()
                ->required()
                ->integer()
                ->minValue(1),
            Forms\Components\Toggle::make('has_online_class_addon')
                ->label('Add-on kelas online')
                ->helperText('Hanya flag dan harga. Integrasi Zoom/Google Classroom menyusul.'),
            Forms\Components\TextInput::make('addon_price_idr')
                ->label('Harga add-on (IDR)')
                ->numeric()
                ->required()
                ->minValue(0)
                ->prefix('Rp'),
            Forms\Components\Toggle::make('is_freepass')
                ->label('FreePass')
                ->helperText('Tenant pada paket ini tidak dijadwalkan ditagih.'),
            Forms\Components\Toggle::make('is_active')
                ->label('Aktif')
                ->helperText('Paket nonaktif tidak bisa dipilih untuk tenant baru. Tenant yang sudah memakainya tetap.')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('interval')
                    ->label('Interval')
                    ->formatStateUsing(fn (PlanInterval $state): string => $state === PlanInterval::Yearly ? 'Tahunan' : 'Bulanan'),
                Tables\Columns\TextColumn::make('price_idr')
                    ->label('Harga')
                    ->formatStateUsing(fn (int $state): string => 'Rp '.number_format($state, 0, ',', '.'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('student_limit')
                    ->label('Kuota siswa')
                    ->sortable(),
                Tables\Columns\TextColumn::make('storage_quota_mb')
                    ->label('Storage (MB)'),
                Tables\Columns\IconColumn::make('is_freepass')
                    ->label('FreePass')
                    ->boolean(),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->hidden(fn (Plan $record): bool => $record->tenants()->exists()),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPlans::route('/'),
            'create' => Pages\CreatePlan::route('/create'),
            'edit' => Pages\EditPlan::route('/{record}/edit'),
        ];
    }
}
