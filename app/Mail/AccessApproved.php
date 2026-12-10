<?php

namespace App\Mail;

use App\Models\AccessRequest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccessApproved extends Mailable
{
    public function __construct(public AccessRequest $accessRequest, public int $credits) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your access is approved');
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.access-approved',
            with: ['appUrl' => url('/')],
        );
    }
}
