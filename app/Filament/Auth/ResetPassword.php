<?php

namespace App\Filament\Auth;

use App\Auth\LoginMessages;
use App\Auth\PasswordResetter;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Http\Responses\Auth\Contracts\PasswordResetResponse;
use Filament\Notifications\Notification;
use Filament\Pages\Auth\PasswordReset\ResetPassword as BaseResetPassword;

class ResetPassword extends BaseResetPassword
{
    public function resetPassword(): ?PasswordResetResponse
    {
        try {
            $this->rateLimit(2);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();
        $reset = app(PasswordResetter::class)->reset(
            null,
            (string) $this->email,
            (string) $this->token,
            (string) $data['password'],
        );

        if (! $reset) {
            Notification::make()
                ->title(LoginMessages::RESET_INVALID)
                ->danger()
                ->send();

            return null;
        }

        Notification::make()
            ->title(LoginMessages::RESET_OK)
            ->success()
            ->send();

        return app(PasswordResetResponse::class);
    }
}
