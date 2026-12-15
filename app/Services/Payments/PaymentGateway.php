<?php

namespace App\Services\Payments;

use App\Models\InvoicePayment;
use App\Models\PaymentAccount;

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
     * @return array{url: string, external_id: string}
     *
     * @throws PaymentException
     */
    public function start(InvoicePayment $payment, PaymentAccount $account, Checkout $checkout): array;

    /**
     * Ask the provider what happened. This is the only thing ever trusted:
     * not the client's browser and not what a webhook claims.
     *
     * @throws PaymentException
     */
    public function check(InvoicePayment $payment, PaymentAccount $account): PaymentState;
}
