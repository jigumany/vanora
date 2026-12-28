<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class PublicContactEnquiryMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array{name:string,email:?string,phone:?string,subject:string,message:string,organisation:string} $enquiry */
    public function __construct(public readonly array $enquiry) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Website enquiry: {$this->enquiry['subject']}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.public-contact-enquiry', with: ['enquiry' => $this->enquiry]);
    }
}
