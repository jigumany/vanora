<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class QuotationUpdateMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, mixed> $details */
    public function __construct(
        public readonly string $brand,
        public readonly string $reference,
        public readonly string $event,
        public readonly array $details,
        public readonly ?string $contactEmail = null,
        public readonly ?string $contactPhone = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->brand}: quotation {$this->reference} update");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.quotation-update', with: [
            'brand' => $this->brand,
            'reference' => $this->reference,
            'event' => str_replace(['Quotation', '.v1'], ['', ''], $this->event),
            'details' => $this->details,
            'portalUrl' => rtrim((string) config('app.frontend_url'), '/').'/quote/access',
            'contactEmail' => $this->contactEmail,
            'contactPhone' => $this->contactPhone,
        ]);
    }
}
