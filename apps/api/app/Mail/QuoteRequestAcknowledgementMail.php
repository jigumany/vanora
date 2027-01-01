<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class QuoteRequestAcknowledgementMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $brand,
        public readonly string $customerName,
        public readonly string $requestReference,
        public readonly string $requestUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->brand}: we received your quotation request");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.quote-request-acknowledgement', with: [
            'brand' => $this->brand,
            'customerName' => $this->customerName,
            'requestReference' => $this->requestReference,
            'requestUrl' => $this->requestUrl,
        ]);
    }
}
