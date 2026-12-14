<?php

namespace App\Enums;

/**
 * Where a client project is, from deposit to delivery.
 */
enum ProjectStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case AwaitingAssets = 'awaiting_assets';
    case InProduction = 'in_production';
    case ClientReview = 'client_review';
    case Revisions = 'revisions';
    case Published = 'published';
    case Delivered = 'delivered';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Awaiting payment',
            self::AwaitingAssets => 'Awaiting assets',
            self::InProduction => 'In production',
            self::ClientReview => 'Client review',
            self::Revisions => 'Revisions',
            self::Published => 'Published',
            self::Delivered => 'Delivered',
        };
    }

    /**
     * The same status in words for the client.
     */
    public function clientLabel(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Waiting for your deposit',
            self::AwaitingAssets => 'Waiting for photos or a shoot',
            self::InProduction => 'Being built',
            self::ClientReview => 'Ready for your review',
            self::Revisions => 'Making your changes',
            self::Published => 'Published',
            self::Delivered => 'Delivered',
        };
    }

    /**
     * The work has been shown to the client, so they may preview it.
     */
    public function isShared(): bool
    {
        return in_array($this, [self::ClientReview, self::Revisions, self::Published, self::Delivered], true);
    }

    public function isFinished(): bool
    {
        return in_array($this, [self::Published, self::Delivered], true);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $status): array => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
