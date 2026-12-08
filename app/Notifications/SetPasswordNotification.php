<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $token,
        public ?string $accountLabel = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tenantName = $notifiable instanceof User ? $notifiable->tenant?->name : null;
        $label = $this->accountLabel ?? 'Admin Tenant';
        $subject = $this->accountLabel === null
            ? 'Atur kata sandi admin tenant'
            : 'Atur kata sandi akun '.$label;

        return (new MailMessage)
            ->subject($subject)
            ->line('Akun '.$label.($tenantName ? ' untuk '.$tenantName : '').' sudah dibuat.')
            ->line('Gunakan tautan berikut untuk mengatur kata sandi, lalu masuk lewat halaman login tenant.')
            ->action('Atur kata sandi', $this->setPasswordUrl($notifiable))
            ->line('Tautan ini kedaluwarsa dalam '.config('auth.passwords.users.expire').' menit.')
            ->line('Jika Anda tidak mengharapkan akun ini, abaikan email ini.');
    }

    protected function setPasswordUrl(object $notifiable): string
    {
        if (! $notifiable instanceof User || $notifiable->tenant === null) {
            return url('/');
        }

        return route('tenant.password.reset', [
            'tenant' => $notifiable->tenant->slug,
            'token' => $this->token,
            'email' => $notifiable->email,
        ]);
    }
}
