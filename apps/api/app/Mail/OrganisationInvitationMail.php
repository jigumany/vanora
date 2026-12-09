<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrganisationInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $organisationName, public readonly string $invitationUrl, public readonly int $expiryHours) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "You’re invited to join {$this->organisationName} on Vanora");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.organisation-invitation', with: [
            'organisationName' => $this->organisationName,
            'invitationUrl' => $this->invitationUrl,
            'expiryHours' => $this->expiryHours,
        ]);
    }
}
