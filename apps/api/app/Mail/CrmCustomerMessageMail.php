<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class CrmCustomerMessageMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $brand, public readonly ?string $subjectLine, public readonly string $bodyText) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine ?: 'A message from '.$this->brand);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.crm-customer-message', with: ['brand' => $this->brand, 'bodyText' => $this->bodyText]);
    }
}
