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
    public function __construct(public readonly string $reference, public readonly array $event, public readonly string $brand = 'Vanora', public readonly ?string $contactEmail = null, public readonly ?string $contactPhone = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->brand}: booking {$this->reference} update");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.booking-update', with: ['reference' => $this->reference, 'event' => $this->event,
            'brand' => $this->brand, 'contactEmail' => $this->contactEmail, 'contactPhone' => $this->contactPhone]);
    }
}
