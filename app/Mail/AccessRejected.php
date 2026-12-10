<?php

namespace App\Mail;

use App\Models\AccessRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccessRejected extends Mailable
{
    public function __construct(public AccessRequest $accessRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'We could not verify your order');
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.access-rejected',
            with: ['appUrl' => url('/')],
        );
    }
}
