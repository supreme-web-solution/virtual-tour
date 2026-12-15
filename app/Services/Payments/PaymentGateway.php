<?php

namespace App\Services\Payments;

interface PaymentGateway
{
    /**
     * Ask the provider whether these keys work. Returns the credentials to save.
     *
     * @param  array<string, string>  $credentials
     * @return array<string, string>
     *
     * @throws PaymentException
     */
    public function verify(array $credentials): array;

    /**
     * Open the provider's payment page for one attempt.
     *
     * @param  array<string, string>  $credentials
     * @return array{url: string, external_id: string}
     *
     * @throws PaymentException
     */
    public function start(Charge $charge, array $credentials, Checkout $checkout): array;

    /**
     * Ask the provider what happened. This is the only thing ever trusted:
     * not the client's browser and not what a webhook claims.
     *
     * @param  array<string, string>  $credentials
     *
     * @throws PaymentException
     */
    public function check(Charge $charge, array $credentials): PaymentState;
}
