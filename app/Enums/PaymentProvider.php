<?php

namespace App\Enums;

use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PayPalGateway;
use App\Services\Payments\RecurringGateway;
use App\Services\Payments\StripeGateway;

/**
 * Who an agency can collect card payments through, each with its own account.
 */
enum PaymentProvider: string
{
    case Stripe = 'stripe';
    case PayPal = 'paypal';

    /** The same provider, for monthly subscriptions. */
    public function recurring(): RecurringGateway
    {
        return app(match ($this) {
            self::Stripe => StripeGateway::class,
            self::PayPal => PayPalGateway::class,
        });
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Stripe => 'Stripe',
            self::PayPal => 'PayPal',
        };
    }

    public function gateway(): PaymentGateway
    {
        return app(match ($this) {
            self::Stripe => StripeGateway::class,
            self::PayPal => PayPalGateway::class,
        });
    }

    public function bestFor(): string
    {
        return match ($this) {
            self::Stripe => 'Cards, Apple Pay and Google Pay. The usual choice in the US, UK, Europe, Canada and Australia.',
            self::PayPal => 'PayPal balance or card, almost anywhere.',
        };
    }

    /**
     * Currencies this provider can charge. Invoices are always charged in
     * their own currency, so clients are never surprised by a conversion.
     *
     * @return list<string>
     */
    public function currencies(): array
    {
        return match ($this) {
            self::Stripe => ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'NZD', 'SGD', 'AED', 'INR', 'ZAR', 'KES', 'GHS'],
            self::PayPal => ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'NZD', 'SGD'],
        };
    }

    public function keysUrl(): string
    {
        return match ($this) {
            self::Stripe => 'https://dashboard.stripe.com/apikeys',
            self::PayPal => 'https://developer.paypal.com/dashboard/applications',
        };
    }

    /**
     * What the agency pastes to connect.
     *
     * @return list<array{name: string, label: string, placeholder: string}>
     */
    public function fields(): array
    {
        return match ($this) {
            self::Stripe => [['name' => 'secret_key', 'label' => 'Secret key', 'placeholder' => 'sk_live_…']],
            self::PayPal => [
                ['name' => 'client_id', 'label' => 'Client ID', 'placeholder' => 'From your PayPal app'],
                ['name' => 'client_secret', 'label' => 'Client secret', 'placeholder' => 'From your PayPal app'],
            ],
        };
    }
}
