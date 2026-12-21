<?php

namespace App\Notifications;

use App\Models\Invoice;
use App\Tenancy\TenantQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoicePaidNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $invoiceId) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invoice = TenantQuery::findAny(Invoice::class, $this->invoiceId);

        if (! $invoice instanceof Invoice) {
            throw new \RuntimeException('Invoice tidak ditemukan.');
        }

        $invoice->loadMissing('tenant');

        return (new MailMessage)
            ->subject('Invoice '.$invoice->number.' lunas')
            ->line('Pembayaran invoice '.$invoice->number.' untuk '.$invoice->tenant?->name.' sudah dicatat.')
            ->line('Langganan diperpanjang sampai '.$invoice->period_end->format('d-m-Y').'.');
    }
}
