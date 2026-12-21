<?php

namespace App\Mail;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoiceIssuedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        $this->invoice->loadMissing('tenant');

        return new Envelope(
            subject: 'Invoice '.$this->invoice->number.' untuk '.($this->invoice->tenant?->name ?? 'tenant'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.invoice-issued',
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $invoice = $this->invoice->loadMissing(['tenant', 'plan']);

        return [
            Attachment::fromData(
                fn (): string => Pdf::loadView('invoices.pdf', ['invoice' => $invoice])->output(),
                $invoice->number.'.pdf',
            )->withMime('application/pdf'),
        ];
    }
}
