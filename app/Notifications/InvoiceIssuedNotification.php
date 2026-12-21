<?php

namespace App\Notifications;

use App\Billing\InvoicePdf;
use App\Models\Invoice;
use App\Tenancy\TenantQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvoiceIssuedNotification extends Notification implements ShouldQueue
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
        $invoice = $this->invoice();
        $pdf = app(InvoicePdf::class)->bytes($invoice);

        return (new MailMessage)
            ->subject('Invoice '.$invoice->number)
            ->line('Invoice '.$invoice->number.' untuk '.$invoice->tenant?->name.' sudah terbit.')
            ->line('Periode '.$invoice->period_start->format('d-m-Y').' s/d '.$invoice->period_end->format('d-m-Y').'.')
            ->line('Total Rp '.number_format($invoice->totalIdr(), 0, ',', '.').'. Status: '.$invoice->status->label().'.')
            ->line('PDF invoice terlampir.')
            ->attachData($pdf, $invoice->number.'.pdf', ['mime' => 'application/pdf']);
    }

    private function invoice(): Invoice
    {
        $invoice = TenantQuery::findAny(Invoice::class, $this->invoiceId);

        if (! $invoice instanceof Invoice) {
            throw new \RuntimeException('Invoice tidak ditemukan.');
        }

        return $invoice->loadMissing(['tenant', 'plan']);
    }
}
