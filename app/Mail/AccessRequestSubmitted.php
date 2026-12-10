<?php

namespace App\Mail;

use App\Models\AccessRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent to the shop owner when a customer submits an Etsy order ID. */
class AccessRequestSubmitted extends Mailable
{
    public function __construct(public AccessRequest $accessRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New access request: Etsy order '.$this->accessRequest->etsy_order_id);
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.access-request-submitted',
            with: ['adminUrl' => url('/admin')],
        );
    }
}
