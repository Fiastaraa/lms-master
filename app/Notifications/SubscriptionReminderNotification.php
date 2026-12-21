<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Tenancy\TenantQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $tenantId,
        public string $headline,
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
        $tenant = TenantQuery::findAny(Tenant::class, $this->tenantId);

        $name = $tenant instanceof Tenant ? $tenant->name : 'bimbel';
        $ends = $tenant instanceof Tenant ? $tenant->subscription_ends_at?->format('d-m-Y') : null;
        $grace = $tenant instanceof Tenant ? $tenant->grace_ends_at?->format('d-m-Y') : null;

        return (new MailMessage)
            ->subject($this->headline.' — '.$name)
            ->line($this->headline.' untuk '.$name.'.')
            ->line('Akhir periode berbayar: '.($ends ?? '—').'.')
            ->line('Akses tetap penuh sampai '.($grace ?? '—').'. Setelah itu semua akun diblokir.')
            ->line('Perpanjang lewat invoice, atau hubungi pemilik platform.');
    }
}
