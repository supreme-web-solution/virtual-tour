<?php

namespace Tests\Fakes;

use App\Contracts\Agency\BusinessFinder;
use App\Services\Agency\Discovery\BusinessQuery;
use App\Services\Agency\Discovery\FinderResult;
use App\Services\Agency\Discovery\FoundBusiness;
use Throwable;

class FakeBusinessFinder implements BusinessFinder
{
    /** @var list<BusinessQuery> */
    public array $queries = [];

    /** @var list<string> */
    public array $polls = [];

    /**
     * Each start or poll returns the next queued response.
     *
     * @param  list<FinderResult|Throwable>  $responses
     */
    public function __construct(public array $responses = [], public bool $configured = true) {}

    /**
     * @param  list<FoundBusiness>  $businesses
     */
    public static function completed(array $businesses, string $jobId = 'job-1'): FinderResult
    {
        return new FinderResult(FinderResult::COMPLETED, $jobId, $businesses);
    }

    public function name(): string
    {
        return 'mindcase';
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function start(BusinessQuery $query): FinderResult
    {
        $this->queries[] = $query;

        return $this->next();
    }

    public function poll(string $jobId): FinderResult
    {
        $this->polls[] = $jobId;

        return $this->next();
    }

    protected function next(): FinderResult
    {
        $response = array_shift($this->responses) ?? new FinderResult(FinderResult::RUNNING, 'job-1');

        if ($response instanceof Throwable) {
            throw $response;
        }

        return $response;
    }
}
