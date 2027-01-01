<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class QuoteRequestLeadMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array{reference:string,customer_name:string,customer_email:string,customer_phone:?string,service:string,collection:string,delivery:string,preferred_date:string,preferred_window:?string,items:list<array{name:string,quantity:int}>,instructions:?string,organisation:string,crm_url:string,preliminary_estimate:?array{currency:string,total_minor:int,line_items:array,assumptions:array}} $details */
    public function __construct(public readonly array $details) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "New quote request: {$this->details['customer_name']}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.quote-request-lead', with: ['details' => $this->details]);
    }
}
