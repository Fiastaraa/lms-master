<?php

namespace App\Filament\App\Resources;

use App\Auth\PermissionTeam;
use App\Authorization\RoleName;
use App\Filament\App\Resources\UserResource\EnrollInCourses;
use App\Filament\App\Resources\UserResource\Pages;
use App\Filament\App\Resources\UserResource\ResetUserPassword;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\Username;
use App\Tenancy\TenantQuery;
use App\Users\PasswordSetup;
use App\Users\UserDirectory;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Pengguna';

    protected static ?string $modelLabel = 'pengguna';

    protected static ?string $pluralModelLabel = 'pengguna';

    protected static ?string $slug = 'users';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $tenantOwnershipRelationshipName = 'tenant';

    /**
     * @return array<string, string>
     */
    public static function staffRoles(): array
    {
        return [
            RoleName::Kurikulum->value => RoleName::Kurikulum->label(),
            RoleName::Guru->value => RoleName::Guru->label(),
            RoleName::Mentor->value => RoleName::Mentor->label(),
        ];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Akun')
                ->schema([
                    Forms\Components\Radio::make('account_kind')
                        ->label('Jenis akun')
                        ->options([
                            'siswa' => 'Siswa',
                            'staf' => 'Staf',
                        ])
                        ->default('siswa')
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state): void {
                            $set('role', $state === 'siswa' ? RoleName::Siswa->value : null);

                            if ($state === 'siswa') {
                                $set('password_mode', PasswordSetup::Set->value);
                            }
                        }),
                    Forms\Components\Select::make('role')
                        ->label('Peran')
                        ->options(fn (Get $get): array => $get('account_kind') === 'staf'
                            ? self::staffRoles()
                            : [RoleName::Siswa->value => RoleName::Siswa->label()])
                        ->default(RoleName::Siswa->value)
                        ->required()
                        ->live()
                        ->rule(function (Get $get) {
                            $allowed = $get('account_kind') === 'staf'
                                ? array_keys(self::staffRoles())
                                : [RoleName::Siswa->value];

                            return Rule::in($allowed);
                        })
                        ->validationMessages([
                            'in' => 'Peran itu tidak boleh diberikan.',
                            'required' => 'Peran wajib dipilih.',
                        ])
                        ->helperText('Admin tenant tidak bisa membuat super admin atau admin tenant lain.'),
                    Forms\Components\TextInput::make('name')
                        ->label('Nama')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\TextInput::make('username')
                        ->label('Username')
                        ->maxLength(30)
                        ->required(fn (Get $get): bool => $get('account_kind') !== 'staf')
                        ->helperText('Huruf kecil, angka, titik, dan garis bawah, 3–30 karakter. Wajib untuk siswa. Unik di bimbel ini.')
                        ->rule(function (Get $get, ?User $record) {
                            return function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                                $username = blank($value) ? null : Username::normalizeLogin((string) $value);

                                if ($username === null) {
                                    if ($get('account_kind') !== 'staf') {
                                        $fail('Username siswa wajib diisi.');
                                    }

                                    return;
                                }

                                if (! Username::isValid($username)) {
                                    $fail(Username::MESSAGE);
                                }

                                $tenant = Filament::getTenant();

                                if (! $tenant instanceof Tenant) {
                                    $fail('Bimbel tidak aktif.');

                                    return;
                                }

                                $taken = TenantQuery::forTenant(User::class, $tenant->getKey())
                                    ->where('username', $username)
                                    ->when($record, fn (Builder $query) => $query->whereKeyNot($record->id))
                                    ->exists();

                                if ($taken) {
                                    $fail('Username ini sudah dipakai di bimbel ini.');
                                }
                            };
                        }),
                    Forms\Components\TextInput::make('email')
                        ->label('Email')
                        ->maxLength(255)
                        ->required(fn (Get $get): bool => $get('account_kind') === 'staf')
                        ->helperText('Wajib untuk staf. Opsional untuk siswa. Siswa tanpa email masuk dengan username.')
                        ->rule(function (Get $get, ?User $record) {
                            return function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                                $email = blank($value) ? null : mb_strtolower(trim((string) $value));

                                if ($email === null) {
                                    if ($get('account_kind') === 'staf') {
                                        $fail('Email staf wajib diisi.');
                                    }

                                    return;
                                }

                                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                                    $fail('Email tidak valid.');
                                }

                                $tenant = Filament::getTenant();

                                if (! $tenant instanceof Tenant) {
                                    $fail('Bimbel tidak aktif.');

                                    return;
                                }

                                $taken = TenantQuery::forTenant(User::class, $tenant->getKey())
                                    ->where('email', $email)
                                    ->when($record, fn (Builder $query) => $query->whereKeyNot($record->id))
                                    ->exists();

                                if ($taken) {
                                    $fail('Email ini sudah dipakai di bimbel ini.');
                                }
                            };
                        }),
                    Forms\Components\Toggle::make('is_active')
                        ->label('Aktif')
                        ->default(true)
                        ->helperText('Hanya siswa aktif yang dihitung ke kuota paket.'),
                    Forms\Components\Select::make('mentor_ids')
                        ->label('Mentor')
                        ->multiple()
                        ->searchable()
                        ->visible(fn (Get $get): bool => $get('account_kind') !== 'staf')
                        ->helperText('Hanya admin tenant yang boleh mengubah penugasan ini.')
                        ->options(function (): array {
                            $tenant = Filament::getTenant();

                            if (! $tenant instanceof Tenant) {
                                return [];
                            }

                            $previous = getPermissionsTeamId();
                            setPermissionsTeamId($tenant->id);

                            try {
                                return TenantQuery::forTenant(User::class, $tenant->id)
                                    ->role(RoleName::Mentor->value)
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all();
                            } finally {
                                setPermissionsTeamId($previous);
                            }
                        }),
                ]),
            Forms\Components\Section::make('Kata sandi awal')
                ->visibleOn('create')
                ->schema([
                    Forms\Components\Radio::make('password_mode')
                        ->label('Cara mengatur')
                        ->options(fn (Get $get): array => $get('account_kind') === 'staf'
                            ? [
                                PasswordSetup::Set->value => PasswordSetup::Set->label(),
                                PasswordSetup::Generate->value => PasswordSetup::Generate->label(),
                                PasswordSetup::Invite->value => PasswordSetup::Invite->label(),
                            ]
                            : [
                                PasswordSetup::Set->value => PasswordSetup::Set->label(),
                                PasswordSetup::Generate->value => PasswordSetup::Generate->label(),
                            ])
                        ->default(PasswordSetup::Set->value)
                        ->required()
                        ->live()
                        ->rule(function (Get $get) {
                            $allowed = [PasswordSetup::Set->value, PasswordSetup::Generate->value];

                            if ($get('account_kind') === 'staf') {
                                $allowed[] = PasswordSetup::Invite->value;
                            }

                            return Rule::in($allowed);
                        }),
                    Forms\Components\TextInput::make('password')
                        ->label('Kata sandi')
                        ->password()
                        ->revealable()
                        ->visible(fn (Get $get): bool => $get('password_mode') === PasswordSetup::Set->value)
                        ->required(fn (Get $get): bool => $get('password_mode') === PasswordSetup::Set->value)
                        ->dehydrated(fn (Get $get): bool => $get('password_mode') === PasswordSetup::Set->value)
                        ->rule(fn (Get $get) => $get('password_mode') === PasswordSetup::Set->value
                            ? ['required', 'string', 'min:8', 'confirmed']
                            : ['nullable'])
                        ->validationMessages([
                            'min' => 'Kata sandi minimal 8 karakter.',
                            'confirmed' => 'Konfirmasi kata sandi tidak sama.',
                            'required' => 'Isi kata sandi, atau pilih cara lain.',
                        ]),
                    Forms\Components\TextInput::make('password_confirmation')
                        ->label('Ulangi kata sandi')
                        ->password()
                        ->revealable()
                        ->visible(fn (Get $get): bool => $get('password_mode') === PasswordSetup::Set->value)
                        ->required(fn (Get $get): bool => $get('password_mode') === PasswordSetup::Set->value)
                        ->dehydrated(fn (Get $get): bool => $get('password_mode') === PasswordSetup::Set->value),
                ]),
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
                Tables\Columns\TextColumn::make('username')
                    ->label('Username')
                    ->searchable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('role_label')
                    ->label('Peran')
                    ->badge()
                    ->state(function (User $record): string {
                        $name = $record->roles->first()?->name;

                        return RoleName::tryFrom((string) $name)?->label() ?? '—';
                    }),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
                Tables\Columns\TextColumn::make('mentors.name')
                    ->label('Mentor')
                    ->placeholder('—'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->label('Peran')
                    ->options([
                        RoleName::AdminTenant->value => RoleName::AdminTenant->label(),
                        ...self::staffRoles(),
                        RoleName::Siswa->value => RoleName::Siswa->label(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! is_string($value) || RoleName::tryFrom($value) === null || $value === RoleName::SuperAdmin->value) {
                            return $query;
                        }

                        return $query->role($value);
                    }),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Status')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),
            ])
            ->defaultSort('name')
            ->recordUrl(fn (User $record): ?string => static::canEdit($record)
                ? static::getUrl('edit', ['record' => $record])
                : null)
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('resetPassword')
                    ->label('Atur ulang kata sandi')
                    ->icon('heroicon-o-key')
                    ->modalHeading('Atur ulang kata sandi')
                    ->modalDescription('Berlaku juga untuk siswa tanpa email. Email tidak dikirim.')
                    ->modalSubmitActionLabel('Simpan kata sandi')
                    ->visible(fn (User $record): bool => auth()->user()?->can('resetPassword', $record) ?? false)
                    ->form(ResetUserPassword::schema())
                    ->successNotification(null)
                    ->action(fn (User $record, array $data) => ResetUserPassword::apply($record, $data)),
                Tables\Actions\DeleteAction::make(),
                EnrollInCourses::rowAction(),
            ])
            ->bulkActions([
                EnrollInCourses::bulkAction(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $actor = auth()->user();

        if ($actor instanceof User) {
            setPermissionsTeamId(PermissionTeam::idFor($actor));
            $actor->unsetRelation('roles');
            $actor->unsetRelation('permissions');
        }

        $query = parent::getEloquentQuery();

        if (! $actor instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        return app(UserDirectory::class)
            ->constrain($query, $actor)
            ->with(['roles', 'mentors']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
