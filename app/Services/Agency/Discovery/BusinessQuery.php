<?php

namespace App\Services\Agency\Discovery;

final readonly class BusinessQuery
{
    /**
     * @param  string  $website  any, with or without
     */
    public function __construct(
        public string $keyword,
        public string $location,
        public int $maxResults = 20,
        public string $website = 'any',
        public ?float $minRating = null,
    ) {}
}
