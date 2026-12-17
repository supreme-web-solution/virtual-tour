<?php

namespace App\Services\Agency\Discovery;

/**
 * One business returned by a search, in the provider-neutral shape that is
 * stored on the search and later turned into a prospect.
 */
final readonly class FoundBusiness
{
    public function __construct(
        public string $placeId,
        public string $name,
        public ?string $address = null,
        public ?string $city = null,
        public ?string $country = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $website = null,
        public ?string $mapsUrl = null,
        public ?float $rating = null,
        public ?int $reviewsCount = null,
        public ?string $type = null,
        public bool $closed = false,
        public ?float $latitude = null,
        public ?float $longitude = null,
    ) {}

    /**
     * @return array{place_id: string, name: string, address: string|null, city: string|null, country: string|null, phone: string|null, email: string|null, website: string|null, maps_url: string|null, rating: float|null, reviews_count: int|null, type: string|null, closed: bool, latitude: float|null, longitude: float|null}
     */
    public function toArray(): array
    {
        return [
            'place_id' => $this->placeId,
            'name' => $this->name,
            'address' => $this->address,
            'city' => $this->city,
            'country' => $this->country,
            'phone' => $this->phone,
            'email' => $this->email,
            'website' => $this->website,
            'maps_url' => $this->mapsUrl,
            'rating' => $this->rating,
            'reviews_count' => $this->reviewsCount,
            'type' => $this->type,
            'closed' => $this->closed,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }
}
