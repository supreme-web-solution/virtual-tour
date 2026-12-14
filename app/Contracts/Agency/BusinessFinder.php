<?php

namespace App\Contracts\Agency;

use App\Services\Agency\Discovery\BusinessQuery;
use App\Services\Agency\Discovery\FinderResult;
use Illuminate\Http\Client\RequestException;

/**
 * Finds local businesses (name, contact details, rating) for an agency to
 * pitch virtual tours to. Searches can take a while, so a search is started
 * and then checked on until the provider finishes.
 */
interface BusinessFinder
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * Start a search, returning the results straight away if it finishes quickly.
     *
     * @throws RequestException
     */
    public function start(BusinessQuery $query): FinderResult;

    /**
     * Check on a search the provider is still running.
     *
     * @throws RequestException
     */
    public function poll(string $jobId): FinderResult;
}
