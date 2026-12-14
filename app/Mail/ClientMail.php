<?php

namespace App\Mail;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A short note to a client with a button into their portal. Sent from the
 * platform's address under the agency's name, with replies to the sender.
 */
class ClientMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $agencyName,
        public string $replyToEmail,
        public string $replyToName,
        public string $emailSubject,
        public string $messageBody,
        public string $buttonUrl,
        public string $buttonLabel,
        public ?string $accentColor = null,
    ) {}

    public static function compose(Workspace $workspace, User $sender, string $subject, string $body, string $url, string $label): self
    {
        return new self(
            agencyName: $workspace->brandName(),
            replyToEmail: $sender->email,
            replyToName: "{$sender->name} ({$workspace->brandName()})",
            emailSubject: $subject,
            messageBody: $body,
            buttonUrl: $url,
            buttonLabel: $label,
            accentColor: $workspace->brand()['primary_color'],
        );
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $this->agencyName),
            replyTo: [new Address($this->replyToEmail, $this->replyToName)],
            subject: $this->emailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.client', text: 'mail.client-text');
    }
}
