<?php

namespace App\Enums;

/**
 * The kinds of businesses an agency sells virtual tours to.
 */
enum AgencyMarket: string
{
    case RealEstate = 'real_estate';
    case Hotels = 'hotels';
    case Restaurants = 'restaurants';
    case Commercial = 'commercial';
    case Schools = 'schools';
    case Automotive = 'automotive';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::RealEstate => 'Real estate',
            self::Hotels => 'Hotels & hospitality',
            self::Restaurants => 'Restaurants & venues',
            self::Commercial => 'Commercial property',
            self::Schools => 'Schools & universities',
            self::Automotive => 'Automotive',
            self::Other => 'Other businesses',
        };
    }

    /**
     * One line on why this kind of business buys virtual tours.
     */
    public function pitch(): string
    {
        return match ($this) {
            self::RealEstate => 'Listings with a virtual tour get more serious enquiries and sell faster.',
            self::Hotels => 'Guests walk through rooms and facilities before they book.',
            self::Restaurants => 'Diners and event planners see the space before they reserve.',
            self::Commercial => 'Tenants shortlist offices, shops and warehouses without a site visit.',
            self::Schools => 'Prospective students and parents tour the campus from anywhere.',
            self::Automotive => 'Buyers explore the showroom and vehicles online.',
            self::Other => 'Any business with a space worth showing can open its doors online.',
        };
    }

    /**
     * A website headline aimed at this kind of business.
     */
    public function headline(): string
    {
        return match ($this) {
            self::RealEstate => 'Sell properties faster with immersive 360° tours',
            self::Hotels => 'Let guests walk through your hotel before they book',
            self::Restaurants => 'Show off your venue with an immersive 360° tour',
            self::Commercial => 'Lease space faster with 360° virtual tours',
            self::Schools => 'Give every prospective student a campus visit',
            self::Automotive => 'Bring your showroom online with 360° tours',
            self::Other => 'Immersive 360° virtual tours for your business',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $market): array => ['value' => $market->value, 'label' => $market->label()], self::cases());
    }
}
