<?php

namespace App\Filament\Auth;

use App\Auth\PasswordResetter;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Auth\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;

class RequestPasswordReset extends BaseRequestPasswordReset
{
    public function request(): void
    {
        try {
            $this->rateLimit(2);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        $data = $this->form->getState();
        $result = app(PasswordResetter::class)->request((string) $data['email'], null);

        $notification = Notification::make()->title($result->message);

        if ($result->successful) {
            $notification->success();
        } else {
            $notification->danger();
        }

        $notification->send();

        if ($result->successful) {
            $this->form->fill();
        }
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Username atau email')
            ->required()
            ->autocomplete('username')
            ->autofocus();
    }
}
