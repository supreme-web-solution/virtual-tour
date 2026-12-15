<?php

namespace App\Services\Agency;

use App\Enums\AgencyMarket;
use App\Enums\ProspectSource;
use App\Models\Prospect;
use App\Models\Workspace;
use Illuminate\Support\Str;

/**
 * Reads prospects from a CSV file. Columns are matched by their heading
 * (e.g. "Business name", "Phone", "Website"), so exports from most tools
 * work without editing. Rows already in the list are skipped.
 */
class ProspectImporter
{
    public const MAX_ROWS = 2000;

    public function __construct(protected SpreadsheetFile $file) {}

    /**
     * Headings each field is recognised by, after lower-casing and trimming.
     *
     * @var array<string, list<string>>
     */
    public const HEADINGS = [
        'name' => ['name', 'business', 'business name', 'company', 'company name', 'title', 'organisation', 'organization'],
        'contact_name' => ['contact', 'contact name', 'contact person', 'owner', 'first name'],
        'email' => ['email', 'e-mail', 'email address'],
        'phone' => ['phone', 'phone number', 'telephone', 'tel', 'mobile'],
        'website' => ['website', 'url', 'web', 'site', 'domain'],
        'address' => ['address', 'street', 'full address', 'street address'],
        'city' => ['city', 'town'],
        'country' => ['country'],
        'category' => ['category', 'type', 'industry', 'business type'],
        'rating' => ['rating', 'stars', 'google rating'],
        'reviews_count' => ['reviews', 'review count', 'reviews count', 'number of reviews'],
        'maps_url' => ['maps url', 'google maps', 'maps link', 'google maps url', 'map'],
        'notes' => ['notes', 'note', 'comments'],
    ];

    /**
     * @return array{imported: int, skipped: int, unknown_columns: list<string>}
     */
    public function import(Workspace $workspace, string $path, string $extension = 'csv'): array
    {
        $headings = null;
        $columns = [];
        $imported = $skipped = $rows = 0;

        foreach ($this->file->rows($path, $extension) as $row) {
            if ($headings === null) {
                $headings = $row;
                $columns = $this->mapColumns($headings);
                abort_unless(isset($columns['name']), 422, __('Add a column called "Name" or "Business name".'));

                continue;
            }

            if ($rows >= self::MAX_ROWS) {
                break;
            }

            if (array_filter($row, fn ($value) => trim((string) $value) !== '') === []) {
                continue;
            }

            $rows++;
            $data = $this->rowData($row, $columns);

            if ($data === null || $this->alreadyListed($workspace, $data)) {
                $skipped++;

                continue;
            }

            $prospect = new Prospect($data);
            $prospect->workspace_id = $workspace->id;
            $prospect->source = ProspectSource::Import;
            $prospect->save();
            $imported++;
        }

        abort_if($headings === null, 422, __('The file is empty.'));

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'unknown_columns' => array_values(array_filter(
                array_map(fn ($heading) => trim((string) $heading), $headings),
                fn (string $heading, int $index) => $heading !== '' && ! in_array($index, $columns, true),
                ARRAY_FILTER_USE_BOTH,
            )),
        ];
    }

    /**
     * @param  array<int, string|null>  $headings
     * @return array<string, int>
     */
    protected function mapColumns(array $headings): array
    {
        $columns = [];

        foreach ($headings as $index => $heading) {
            $normalised = Str::of((string) $heading)->replace("\u{FEFF}", '')->lower()->replace(['_', '-'], ' ')->squish()->toString();

            foreach (self::HEADINGS as $field => $names) {
                if (! isset($columns[$field]) && in_array($normalised, $names, true)) {
                    $columns[$field] = $index;
                }
            }
        }

        return $columns;
    }

    /**
     * @param  array<int, string|null>  $row
     * @param  array<string, int>  $columns
     * @return array<string, mixed>|null
     */
    protected function rowData(array $row, array $columns): ?array
    {
        $value = fn (string $field, int $max): ?string => isset($columns[$field])
            ? (Str::limit(trim((string) ($row[$columns[$field]] ?? '')), $max, '') ?: null)
            : null;

        $name = $value('name', 160);

        if ($name === null) {
            return null;
        }

        $email = $value('email', 255);
        $website = $value('website', 255);
        $rating = is_numeric($value('rating', 10)) ? (float) $value('rating', 10) : null;
        $reviews = (int) preg_replace('/\D/', '', (string) $value('reviews_count', 12));

        return [
            'name' => $name,
            'contact_name' => $value('contact_name', 120),
            'email' => $email && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'phone' => $value('phone', 40),
            'website' => $website ? (str_starts_with($website, 'http') ? $website : "https://{$website}") : null,
            'address' => $value('address', 255),
            'city' => $value('city', 80),
            'country' => $value('country', 80),
            'category' => $this->category($value('category', 80)),
            'rating' => $rating !== null && $rating >= 0 && $rating <= 5 ? round($rating, 1) : null,
            'reviews_count' => $reviews > 0 ? $reviews : null,
            'maps_url' => $value('maps_url', 2000),
            'notes' => $value('notes', 2000),
        ];
    }

    /**
     * Match a free-text category to one of the agency markets.
     */
    public function category(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = strtolower($text);
        $keywords = [
            AgencyMarket::RealEstate->value => ['real estate', 'realtor', 'estate agent', 'property', 'apartment', 'homes'],
            AgencyMarket::Hotels->value => ['hotel', 'hospitality', 'resort', 'lodge', 'motel', 'inn', 'guest house', 'bnb'],
            AgencyMarket::Restaurants->value => ['restaurant', 'cafe', 'bar', 'venue', 'event', 'lounge', 'club'],
            AgencyMarket::Commercial->value => ['office', 'commercial', 'warehouse', 'retail', 'coworking', 'shop'],
            AgencyMarket::Schools->value => ['school', 'university', 'college', 'academy', 'campus'],
            AgencyMarket::Automotive->value => ['car', 'auto', 'dealership', 'motor', 'vehicle'],
        ];

        foreach ($keywords as $market => $words) {
            foreach ($words as $word) {
                if (str_contains($text, $word)) {
                    return $market;
                }
            }
        }

        return AgencyMarket::Other->value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function alreadyListed(Workspace $workspace, array $data): bool
    {
        return Prospect::where('workspace_id', $workspace->id)
            ->where('name', $data['name'])
            ->where(fn ($query) => $query
                ->when($data['phone'], fn ($inner, $phone) => $inner->orWhere('phone', $phone))
                ->when($data['email'], fn ($inner, $email) => $inner->orWhere('email', $email))
                ->when($data['website'], fn ($inner, $website) => $inner->orWhere('website', $website))
                ->when(! $data['phone'] && ! $data['email'] && ! $data['website'], fn ($inner) => $inner->orWhereRaw('1 = 1')))
            ->exists();
    }
}
