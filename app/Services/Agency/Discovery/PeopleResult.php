<?php

namespace App\Services\Agency\Discovery;

final readonly class PeopleResult
{
    public const COMPLETED = 'completed';

    public const RUNNING = 'running';

    public const FAILED = 'failed';

    /**
     * @param  list<array{domain: string, name: string, title: string|null, seniority: string|null, linkedin_url: string|null, location: string|null}>  $people
     * @param  string|null  $error  Safe to show the agency.
     * @param  string|null  $detail  Raw provider wording, for the logs.
     */
    public function __construct(
        public string $status,
        public ?string $jobId = null,
        public array $people = [],
        public ?string $error = null,
        public ?string $detail = null,
    ) {}
}
