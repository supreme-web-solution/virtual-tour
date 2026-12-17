<?php

namespace App\Services\Payments;

/**
 * A provider that can charge the same card every month.
 */
interface RecurringGateway extends PaymentGateway
{
    /**
     * Open the provider's page to start a monthly subscription.
     *
     * @param  array<string, string>  $credentials
     * @return array{url: string, external_id: string}
     *
     * @throws PaymentException
     */
    public function startSubscription(Charge $charge, array $credentials, Checkout $checkout, int $trialDays): array;

    /**
     * What came of a checkout opened with startSubscription().
     *
     * @param  array<string, string>  $credentials
     *
     * @throws PaymentException
     */
    public function checkoutSubscription(string $externalId, array $credentials): RemoteSubscription;

    /**
     * @param  array<string, string>  $credentials
     *
     * @throws PaymentException
     */
    public function subscription(string $id, array $credentials): RemoteSubscription;

    /**
     * Stop all future charges. Fine to call for one that has already stopped.
     *
     * @param  array<string, string>  $credentials
     *
     * @throws PaymentException
     */
    public function cancelSubscription(string $id, array $credentials): void;

    /**
     * Where the payer changes the card being charged.
     *
     * @param  array<string, string>  $credentials
     *
     * @throws PaymentException
     */
    public function cardUrl(string $id, array $credentials, string $returnUrl): string;
}
