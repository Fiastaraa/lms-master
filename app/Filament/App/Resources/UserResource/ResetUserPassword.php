<?php

namespace App\Filament\App\Resources\UserResource;

use App\Models\User;
use App\Users\PasswordSetup;
use App\Users\TenantUserManager;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;

class ResetUserPassword
{
    /**
     * @return list<Forms\Components\Component>
     */
    public static function schema(): array
    {
        return [
            Forms\Components\Radio::make('password_mode')
                ->label('Cara mengatur')
                ->options([
                    PasswordSetup::Set->value => 'Tentukan sendiri',
                    PasswordSetup::Generate->value => 'Buat acak dan tampilkan sekali',
                ])
                ->default(PasswordSetup::Set->value)
                ->required()
                ->live(),
            Forms\Components\TextInput::make('password')
                ->label('Kata sandi baru')
                ->password()
                ->revealable()
                ->visible(fn (Get $get): bool => $get('password_mode') !== PasswordSetup::Generate->value)
                ->required(fn (Get $get): bool => $get('password_mode') !== PasswordSetup::Generate->value)
                ->rule(fn (Get $get) => $get('password_mode') === PasswordSetup::Generate->value ? ['nullable'] : ['required', 'string', 'min:8', 'confirmed'])
                ->validationMessages([
                    'min' => 'Kata sandi minimal 8 karakter.',
                    'confirmed' => 'Konfirmasi kata sandi tidak sama.',
                    'required' => 'Kata sandi wajib diisi.',
                ]),
            Forms\Components\TextInput::make('password_confirmation')
                ->label('Ulangi kata sandi')
                ->password()
                ->revealable()
                ->visible(fn (Get $get): bool => $get('password_mode') !== PasswordSetup::Generate->value)
                ->required(fn (Get $get): bool => $get('password_mode') !== PasswordSetup::Generate->value)
                ->dehydrated(false),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function apply(User $record, array $data): void
    {
        $actor = auth()->user();

        if (! $actor instanceof User) {
            return;
        }

        $generate = ($data['password_mode'] ?? PasswordSetup::Set->value) === PasswordSetup::Generate->value;
        $plain = app(TenantUserManager::class)->resetPassword(
            $actor,
            $record,
            $generate ? null : (isset($data['password']) ? (string) $data['password'] : null),
            $generate,
        );

        $notification = Notification::make()->success()->title('Kata sandi diperbarui.');

        if ($generate) {
            $notification
                ->title('Kata sandi baru hanya ditampilkan sekali.')
                ->body('Kata sandi baru: '.$plain.'. Simpan sekarang. Kata sandi ini tidak ditampilkan lagi.')
                ->persistent();
        }

        $notification->send();
    }
}
