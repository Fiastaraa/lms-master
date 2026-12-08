<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword
{
    /**
     * @param  mixed  $notifiable
     */
    protected function resetUrl($notifiable): string
    {
        if (! $notifiable instanceof User || $notifiable->tenant_id === null) {
            return route('filament.super.auth.password-reset.reset', [
                'token' => $this->token,
                'email' => $notifiable->email,
            ]);
        }

        return route('tenant.password.reset', [
            'tenant' => $notifiable->tenant->slug,
            'token' => $this->token,
            'email' => $notifiable->email,
        ]);
    }

    /**
     * @param  mixed  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Atur ulang kata sandi')
            ->line('Anda menerima email ini karena ada permintaan reset kata sandi untuk akun Anda.')
            ->action('Atur ulang kata sandi', $this->resetUrl($notifiable))
            ->line('Tautan ini kedaluwarsa dalam '.config('auth.passwords.users.expire').' menit.')
            ->line('Jika Anda tidak meminta reset, abaikan email ini.');
    }
}
