<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * A one-off sales email from an agency to a prospect. It goes out from the
 * platform's sending address under the agency's name, replies go to the
 * team member who sent it, and it always carries an unsubscribe link.
 */
class OutreachMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $agencyName,
        public string $replyToEmail,
        public string $replyToName,
        public string $emailSubject,
        public string $messageBody,
        public string $unsubscribeUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $this->agencyName),
            replyTo: [new Address($this->replyToEmail, $this->replyToName)],
            subject: $this->emailSubject,
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => "<{$this->unsubscribeUrl}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.outreach',
            text: 'mail.outreach-text',
        );
    }
}
