<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ComplianceExpiryReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $organisationName, public readonly string $expiresOn, public readonly string $reminderType) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Compliance document {$this->reminderType} reminder for {$this->organisationName}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.compliance-expiry-reminder', with: [
            'organisationName' => $this->organisationName,
            'expiresOn' => $this->expiresOn,
        ]);
    }
}
