<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingUpdateMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string,mixed> $event */
    public function __construct(public readonly string $reference, public readonly array $event) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Update for Vanora booking {$this->reference}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.booking-update', with: ['reference' => $this->reference, 'event' => $this->event]);
    }
}
