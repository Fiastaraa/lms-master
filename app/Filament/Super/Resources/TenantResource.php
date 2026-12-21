<?php

namespace App\Filament\Super\Resources;

use App\Enums\TenantStatus;
use App\Filament\Schemas\TenantBrandingFields;
use App\Filament\Super\Resources\TenantResource\Pages;
use App\Filament\Support\ChecksPermissions;
use App\Models\Plan;
use App\Models\Tenant;
use App\Rules\TenantSlug;
use App\Tenancy\TenantAdminProvisioner;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TenantResource extends Resource
{
    use ChecksPermissions;

    protected static ?string $model = Tenant::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationLabel = 'Tenant';

    protected static ?string $modelLabel = 'tenant';

    protected static ?string $pluralModelLabel = 'tenant';

    protected static ?string $slug = 'tenants';

    protected static ?int $navigationSort = 10;

    public static function canViewAny(): bool
    {
        return static::allows('tenant.view');
    }

    public static function canCreate(): bool
    {
        return static::allows('tenant.create');
    }

    public static function canEdit(Model $record): bool
    {
        return static::allows('tenant.update');
    }

    public static function canDelete(Model $record): bool
    {
        return static::allows('tenant.delete');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Tenant')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->label('Nama')
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Set $set, Get $get, string $operation): void {
                            if ($operation !== 'create' || filled($get('slug'))) {
                                return;
                            }

                            $set('slug', Str::slug((string) $state));
                        }),
                    Forms\Components\TextInput::make('slug')
                        ->label('Slug')
                        ->required()
                        ->maxLength(255)
                        ->rule(new TenantSlug)
                        ->unique(ignoreRecord: true)
                        ->helperText('Dipakai di URL: /{slug}/login dan /{slug}/admin. Mengubah slug mengubah URL tenant.')
                        ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Str::slug($state) : null),
                    Forms\Components\Select::make('status')
                        ->label('Status')
                        ->options([
                            TenantStatus::Active->value => 'Aktif',
                            TenantStatus::Inactive->value => 'Nonaktif',
                        ])
                        ->required()
                        ->default(TenantStatus::Active->value),
                    Forms\Components\Select::make('plan_id')
                        ->label('Paket')
                        ->options(function (?Tenant $record = null): array {
                            return Plan::query()
                                ->where(function (Builder $query) use ($record): void {
                                    $query->where('is_active', true);

                                    if ($record?->plan_id !== null) {
                                        $query->orWhere('id', $record->plan_id);
                                    }
                                })
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->required()
                        ->searchable()
                        ->live()
                        ->rule(function (?Tenant $record) {
                            return function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                                $plan = Plan::query()->find($value);

                                if (! $plan instanceof Plan) {
                                    $fail('Paket tidak ditemukan.');

                                    return;
                                }

                                if (! $plan->is_active && (int) $record?->plan_id !== (int) $plan->id) {
                                    $fail('Paket nonaktif tidak bisa dipilih.');
                                }
                            };
                        })
                        ->afterStateUpdated(function (mixed $state, Set $set): void {
                            $plan = Plan::query()->find($state);

                            if ($plan?->is_freepass) {
                                $set('is_freepass', true);
                                $set('subscription_ends_at', null);
                                $set('grace_ends_at', null);
                            }
                        }),
                    Forms\Components\Toggle::make('is_freepass')
                        ->label('FreePass')
                        ->helperText('Tidak punya tanggal kedaluwarsa yang memblokir dan tidak dijadwalkan ditagih.')
                        ->live(),
                    Forms\Components\Toggle::make('online_class_addon')
                        ->label('Add-on kelas online')
                        ->helperText('Masuk ke total invoice berikutnya. Integrasi Zoom/Google Classroom menyusul.'),
                    Forms\Components\DatePicker::make('subscription_ends_at')
                        ->label('Berlaku sampai')
                        ->native(true)
                        ->hidden(fn (Get $get): bool => (bool) $get('is_freepass')),
                    Forms\Components\DatePicker::make('grace_ends_at')
                        ->label('Akhir masa tenggang')
                        ->native(true)
                        ->helperText('Setelah tanggal ini akses diblokir. FreePass mengosongkan tanggal ini.')
                        ->hidden(fn (Get $get): bool => (bool) $get('is_freepass')),
                    ...TenantBrandingFields::make(),
                ]),
            Forms\Components\Section::make('Admin Tenant pertama')
                ->description('Akun ini menerima email untuk mengatur kata sandi.')
                ->visibleOn('create')
                ->schema([
                    Forms\Components\TextInput::make('admin_name')
                        ->label('Nama')
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(fn (string $operation): bool => $operation === 'create')
                        ->maxLength(255),
                    Forms\Components\TextInput::make('admin_email')
                        ->label('Email')
                        ->email()
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(fn (string $operation): bool => $operation === 'create')
                        ->maxLength(255),
                ]),
            Forms\Components\Placeholder::make('primary_admin')
                ->label('Admin tenant')
                ->visibleOn('edit')
                ->content(function (?Tenant $record): string {
                    $admin = $record?->primaryAdmin();

                    if ($admin === null) {
                        return 'Belum ada. Gunakan aksi Undang admin di daftar tenant.';
                    }

                    return $admin->name.' ('.$admin->email.')';
                }),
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
                Tables\Columns\TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable(),
                Tables\Columns\TextColumn::make('plan.name')
                    ->label('Paket'),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (TenantStatus $state): string => $state === TenantStatus::Active ? 'Aktif' : 'Nonaktif')
                    ->color(fn (TenantStatus $state): string => $state === TenantStatus::Active ? 'success' : 'danger'),
                Tables\Columns\IconColumn::make('is_freepass')
                    ->label('FreePass')
                    ->boolean(),
                Tables\Columns\TextColumn::make('subscription_ends_at')
                    ->label('Berlaku sampai')
                    ->date('d M Y')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('admin_email')
                    ->label('Admin')
                    ->state(fn (Tenant $record): string => $record->primaryAdmin()?->email ?? '—'),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('activate')
                    ->label('Aktifkan')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Tenant $record): bool => $record->status === TenantStatus::Inactive)
                    ->action(function (Tenant $record): void {
                        $record->update(['status' => TenantStatus::Active]);
                    })
                    ->successNotificationTitle('Tenant diaktifkan.'),
                Tables\Actions\Action::make('deactivate')
                    ->label('Nonaktifkan')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Semua user tenant ini tidak bisa masuk.')
                    ->visible(fn (Tenant $record): bool => $record->status === TenantStatus::Active)
                    ->action(function (Tenant $record): void {
                        $record->update(['status' => TenantStatus::Inactive]);
                    })
                    ->successNotificationTitle('Tenant dinonaktifkan.'),
                Tables\Actions\Action::make('inviteAdmin')
                    ->label('Undang admin')
                    ->icon('heroicon-o-envelope')
                    ->visible(fn (Tenant $record): bool => $record->primaryAdmin() === null)
                    ->form([
                        Forms\Components\TextInput::make('admin_name')
                            ->label('Nama')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('admin_email')
                            ->label('Email')
                            ->email()
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (Tenant $record, array $data): void {
                        try {
                            app(TenantAdminProvisioner::class)->provision(
                                $record,
                                (string) $data['admin_name'],
                                (string) $data['admin_email'],
                            );
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->title($exception->validator->errors()->first())
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Email atur kata sandi dikirim.')
                            ->success()
                            ->send();
                    }),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTenants::route('/'),
            'create' => Pages\CreateTenant::route('/create'),
            'edit' => Pages\EditTenant::route('/{record}/edit'),
        ];
    }
}
