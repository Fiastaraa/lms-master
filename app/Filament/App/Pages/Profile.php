<?php

namespace App\Filament\App\Pages;

use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rules\Unique;

class Profile extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    protected static ?string $navigationLabel = 'Profil';

    protected static ?string $title = 'Profil';

    protected static ?string $slug = 'profile';

    protected static ?int $navigationSort = 30;

    protected static string $view = 'filament.app.pages.form';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User;
    }

    public function mount(): void
    {
        $user = $this->user();

        $this->form->fill([
            'name' => $user->name,
            'email' => $user->email,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                TextInput::make('name')
                    ->label('Nama')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->rule(function (): Unique {
                        $user = $this->user();

                        return Rule::unique('users', 'email')
                            ->where('tenant_id', $user->tenant_id)
                            ->ignore($user->id);
                    }),
                TextInput::make('password')
                    ->label('Kata sandi baru')
                    ->password()
                    ->revealable()
                    ->helperText('Kosongkan jika tidak ingin mengubah kata sandi.')
                    ->nullable()
                    ->rule(Password::default())
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->same('passwordConfirmation')
                    ->live(debounce: 500),
                TextInput::make('passwordConfirmation')
                    ->label('Ulangi kata sandi')
                    ->password()
                    ->revealable()
                    ->visible(fn (Get $get): bool => filled($get('password')))
                    ->required(fn (Get $get): bool => filled($get('password')))
                    ->dehydrated(false),
            ])
            ->statePath('data')
            ->model($this->user());
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $user = $this->user();

        $user->name = (string) $data['name'];
        $user->email = (string) $data['email'];

        if (filled($data['password'] ?? null)) {
            $user->password = (string) $data['password'];
        }

        $user->save();

        if (request()->hasSession() && filled($data['password'] ?? null)) {
            request()->session()->put([
                'password_hash_web' => $user->getAuthPassword(),
            ]);
        }

        Notification::make()
            ->title('Profil disimpan.')
            ->success()
            ->send();

        $this->form->fill([
            'name' => $user->name,
            'email' => $user->email,
            'password' => null,
            'passwordConfirmation' => null,
        ]);
    }

    protected function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
