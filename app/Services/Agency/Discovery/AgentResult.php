<?php

namespace App\Services\Agency\Discovery;

final readonly class AgentResult
{
    public const COMPLETED = 'completed';

    public const RUNNING = 'running';

    public const FAILED = 'failed';

    /**
     * @param  list<array<string, mixed>>  $agents
     * @param  string|null  $error  Safe to show the agency.
     * @param  string|null  $detail  Raw provider wording, for the logs.
     */
    public function __construct(
        public string $status,
        public ?string $jobId = null,
        public array $agents = [],
        public ?string $error = null,
        public ?string $detail = null,
    ) {}
}
