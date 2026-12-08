<?php

namespace App\Filament\Auth;

use App\Auth\LoginAttempt;
use App\Auth\LoginMessages;
use App\Auth\LoginRateLimiter;
use App\Models\User;
use App\Rules\Username;
use Filament\Facades\Filament;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Pages\Auth\Login as BaseLogin;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    public function authenticate(): ?LoginResponse
    {
        $data = $this->form->getState();
        $identifier = (string) $data['email'];
        $ip = request()->ip() ?? '0.0.0.0';
        $attempt = app(LoginAttempt::class);
        $result = $attempt->check($identifier, (string) $data['password'], null, $ip);

        $user = $result->user;

        if (! $result->successful() || ! $user instanceof User) {
            $this->fail($result->message ?? LoginMessages::INVALID);
        }

        if (! $user->canAccessPanel(Filament::getCurrentPanel())) {
            $limiter = app(LoginRateLimiter::class);
            $limiter->hit($limiter->key(null, Username::normalizeLogin($identifier), $ip));
            $this->fail(LoginMessages::NO_PANEL);
        }

        $attempt->establish($user, (bool) ($data['remember'] ?? false), null, $identifier, $ip);

        return app(LoginResponse::class);
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Username atau email')
            ->required()
            ->autocomplete('username')
            ->autofocus()
            ->extraInputAttributes(['tabindex' => 1]);
    }

    protected function fail(string $message): never
    {
        throw ValidationException::withMessages([
            'data.email' => $message,
        ]);
    }
}
