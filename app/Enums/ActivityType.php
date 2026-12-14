<?php

namespace App\Enums;

/**
 * What happened in a prospect's or client's timeline.
 */
enum ActivityType: string
{
    case Note = 'note';
    case Call = 'call';
    case Meeting = 'meeting';
    case Message = 'message';
    case Email = 'email';
    case StageChange = 'stage_change';
    case Converted = 'converted';
    case ProposalSent = 'proposal_sent';
    case ProposalViewed = 'proposal_viewed';
    case ProposalAccepted = 'proposal_accepted';
    case ProposalDeclined = 'proposal_declined';
    case ClientApproved = 'client_approved';
    case RevisionRequested = 'revision_requested';
    case ProjectRequest = 'project_request';
    case InvoiceSent = 'invoice_sent';
    case InvoicePaid = 'invoice_paid';

    public function label(): string
    {
        return match ($this) {
            self::Note => 'Note',
            self::Call => 'Call',
            self::Meeting => 'Meeting',
            self::Message => 'Message sent',
            self::Email => 'Email sent',
            self::StageChange => 'Stage changed',
            self::Converted => 'Became a client',
            self::ProposalSent => 'Proposal sent',
            self::ProposalViewed => 'Proposal opened',
            self::ProposalAccepted => 'Proposal accepted',
            self::ProposalDeclined => 'Proposal declined',
            self::ClientApproved => 'Client approved',
            self::RevisionRequested => 'Changes requested',
            self::ProjectRequest => 'New project request',
            self::InvoiceSent => 'Invoice sent',
            self::InvoicePaid => 'Invoice paid',
        };
    }

    /**
     * Whether this is reaching out to the business (moves "new" prospects on).
     */
    public function isContact(): bool
    {
        return in_array($this, [self::Call, self::Meeting, self::Message, self::Email], true);
    }

    /**
     * The types people log by hand from the timeline.
     *
     * @return list<self>
     */
    public static function loggable(): array
    {
        return [self::Note, self::Call, self::Meeting, self::Message];
    }
}
