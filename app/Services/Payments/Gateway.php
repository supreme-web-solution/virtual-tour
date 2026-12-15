<?php

namespace App\Services\Payments;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Shared plumbing: timeouts and messages people can act on.
 */
abstract class Gateway implements PaymentGateway
{
    abstract protected function name(): string;

    /**
     * @param  Closure(PendingRequest): Response  $call
     */
    protected function send(Closure $call): Response
    {
        try {
            return $call(Http::acceptJson()->connectTimeout(5)->timeout(20));
        } catch (ConnectionException) {
            throw new PaymentException(__(':provider could not be reached. Try again in a moment.', ['provider' => $this->name()]));
        }
    }

    protected function ensureKeyAccepted(Response $response): void
    {
        if (in_array($response->status(), [400, 401, 403], true)) {
            throw new PaymentException(__(':provider did not accept these keys. Check they were copied in full.', ['provider' => $this->name()]));
        }

        if ($response->failed()) {
            throw new PaymentException(__(':provider could not be reached. Try again in a moment.', ['provider' => $this->name()]));
        }
    }

    /**
     * Only the status is logged: a provider's reply can echo keys or client details.
     */
    protected function failed(string $action, Response $response): PaymentException
    {
        Log::warning($this->name().' could not '.$action.'.', ['status' => $response->status()]);

        return new PaymentException(__('The payment page could not be opened. Please try again or use another way to pay.'));
    }
}
