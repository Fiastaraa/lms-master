<?php

namespace App\Mail;

use App\Enums\SubscriptionReminderKind;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Tenant $tenant,
        public SubscriptionReminderKind $kind,
    ) {}

    public function envelope(): Envelope
    {
        $name = $this->tenant->name;

        $subject = match ($this->kind) {
            SubscriptionReminderKind::GraceStarted => 'Masa tenggang '.$name.' sudah dimulai',
            SubscriptionReminderKind::Days30 => 'Pengingat: masa tenggang '.$name.' tinggal 30 hari',
            SubscriptionReminderKind::Days14 => 'Pengingat: masa tenggang '.$name.' tinggal 14 hari',
            SubscriptionReminderKind::Days7 => 'Pengingat: masa tenggang '.$name.' tinggal 7 hari',
            SubscriptionReminderKind::Day1 => 'Pengingat: masa tenggang '.$name.' berakhir besok',
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.subscription-reminder',
        );
    }
}
