<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RegistrationApprovalCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public array $registrationData,
        public string $approvalCode,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Код підтвердження реєстрації PrintService',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.registration-approval-code',
        );
    }
}
