<?php

namespace App\Services\Voice;

use App\Models\Prospect;
use DateTimeZone;

/**
 * The local time zone of a business, so calls reach it inside its own calling hours.
 * States split between two zones use the one most of their people live in.
 */
class ProspectTimezone
{
    private const COUNTRY_NAMES = [
        'UNITED STATES' => 'US',
        'UNITED STATES OF AMERICA' => 'US',
        'USA' => 'US',
        'CANADA' => 'CA',
        'AUSTRALIA' => 'AU',
        'UNITED KINGDOM' => 'GB',
        'UK' => 'GB',
    ];

    /** Countries with more than one zone, by state or province code and name. */
    private const REGIONS = [
        'US' => [
            'America/New_York' => ['CT', 'Connecticut', 'DE', 'Delaware', 'DC', 'District of Columbia', 'FL', 'Florida', 'GA', 'Georgia', 'KY', 'Kentucky', 'ME', 'Maine', 'MD', 'Maryland', 'MA', 'Massachusetts', 'NH', 'New Hampshire', 'NJ', 'New Jersey', 'NY', 'New York', 'NC', 'North Carolina', 'OH', 'Ohio', 'PA', 'Pennsylvania', 'RI', 'Rhode Island', 'SC', 'South Carolina', 'VT', 'Vermont', 'VA', 'Virginia', 'WV', 'West Virginia'],
            'America/Detroit' => ['MI', 'Michigan'],
            'America/Indiana/Indianapolis' => ['IN', 'Indiana'],
            'America/Chicago' => ['AL', 'Alabama', 'AR', 'Arkansas', 'IL', 'Illinois', 'IA', 'Iowa', 'KS', 'Kansas', 'LA', 'Louisiana', 'MN', 'Minnesota', 'MS', 'Mississippi', 'MO', 'Missouri', 'NE', 'Nebraska', 'ND', 'North Dakota', 'OK', 'Oklahoma', 'SD', 'South Dakota', 'TN', 'Tennessee', 'TX', 'Texas', 'WI', 'Wisconsin'],
            'America/Denver' => ['CO', 'Colorado', 'MT', 'Montana', 'NM', 'New Mexico', 'UT', 'Utah', 'WY', 'Wyoming'],
            'America/Boise' => ['ID', 'Idaho'],
            'America/Phoenix' => ['AZ', 'Arizona'],
            'America/Los_Angeles' => ['CA', 'California', 'NV', 'Nevada', 'OR', 'Oregon', 'WA', 'Washington'],
            'America/Anchorage' => ['AK', 'Alaska'],
            'Pacific/Honolulu' => ['HI', 'Hawaii'],
        ],
        'CA' => [
            'America/St_Johns' => ['NL', 'Newfoundland and Labrador'],
            'America/Halifax' => ['NS', 'Nova Scotia', 'PE', 'Prince Edward Island'],
            'America/Moncton' => ['NB', 'New Brunswick'],
            'America/Toronto' => ['ON', 'Ontario', 'QC', 'Quebec', 'Québec'],
            'America/Winnipeg' => ['MB', 'Manitoba'],
            'America/Regina' => ['SK', 'Saskatchewan'],
            'America/Edmonton' => ['AB', 'Alberta', 'NT', 'Northwest Territories'],
            'America/Vancouver' => ['BC', 'British Columbia'],
            'America/Whitehorse' => ['YT', 'Yukon'],
            'America/Iqaluit' => ['NU', 'Nunavut'],
        ],
        'AU' => [
            'Australia/Sydney' => ['NSW', 'New South Wales', 'ACT', 'Australian Capital Territory'],
            'Australia/Melbourne' => ['VIC', 'Victoria'],
            'Australia/Brisbane' => ['QLD', 'Queensland'],
            'Australia/Adelaide' => ['SA', 'South Australia'],
            'Australia/Perth' => ['WA', 'Western Australia'],
            'Australia/Hobart' => ['TAS', 'Tasmania'],
            'Australia/Darwin' => ['NT', 'Northern Territory'],
        ],
    ];

    /** The US state or Canadian province written in the address, e.g. "Marlin, TX 76661" gives "TX". */
    private function stateOf(?Prospect $prospect): string
    {
        $text = trim((string) $prospect?->address.' '.(string) $prospect?->city);

        return preg_match('/\b([A-Z]{2})\b[\s,]*\d{0,5}(?:[\s,-]*[A-Z0-9 ]{0,7})?\s*(?:,|$)/', $text, $match) ? $match[1] : '';
    }

    /** Null when the prospect's location does not settle it. */
    public function for(?Prospect $prospect): ?string
    {
        $country = mb_strtoupper(trim((string) $prospect?->country));
        $country = self::COUNTRY_NAMES[$country] ?? $country;

        if (! preg_match('/^[A-Z]{2}$/', $country)) {
            return null;
        }

        if (isset(self::REGIONS[$country])) {
            $state = mb_strtolower($this->stateOf($prospect));

            foreach (self::REGIONS[$country] as $zone => $states) {
                if (in_array($state, array_map('mb_strtolower', $states), true)) {
                    return $zone;
                }
            }

            return null;
        }

        $zones = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $country);

        return count($zones) === 1 ? $zones[0] : null;
    }
}
