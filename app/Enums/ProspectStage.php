<?php

namespace App\Enums;

/**
 * Where a prospect stands in the sales pipeline.
 */
enum ProspectStage: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Responded = 'responded';
    case Qualified = 'qualified';
    case ProposalSent = 'proposal_sent';
    case Negotiation = 'negotiation';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Contacted => 'Contacted',
            self::Responded => 'Responded',
            self::Qualified => 'Qualified',
            self::ProposalSent => 'Proposal sent',
            self::Negotiation => 'Negotiation',
            self::Won => 'Won',
            self::Lost => 'Lost',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $stage): array => ['value' => $stage->value, 'label' => $stage->label()], self::cases());
    }
}
