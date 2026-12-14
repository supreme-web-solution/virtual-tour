<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sends a business the link to a proposal, with the PDF attached. Like outreach, it goes out from
 * the platform's address under the agency's name, with replies to the sender.
 */
class ProposalMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $agencyName,
        public string $replyToEmail,
        public string $replyToName,
        public string $emailSubject,
        public string $messageBody,
        public string $proposalUrl,
        public ?string $accentColor = null,
        public ?string $pdf = null,
        public string $pdfName = 'proposal.pdf',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), $this->agencyName),
            replyTo: [new Address($this->replyToEmail, $this->replyToName)],
            subject: $this->emailSubject,
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->pdf === null ? [] : [
            Attachment::fromData(fn (): string => (string) $this->pdf, $this->pdfName)->withMime('application/pdf'),
        ];
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.proposal',
            text: 'mail.proposal-text',
        );
    }
}
