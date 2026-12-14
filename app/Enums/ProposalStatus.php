<?php

namespace App\Enums;

/**
 * Where a proposal stands with the business it was sent to.
 */
enum ProposalStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Viewed = 'viewed';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Sent => 'Sent',
            self::Viewed => 'Viewed',
            self::Accepted => 'Accepted',
            self::Declined => 'Declined',
            self::Expired => 'Expired',
        };
    }

    /**
     * Sent and waiting for an answer.
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Sent, self::Viewed], true);
    }
}
