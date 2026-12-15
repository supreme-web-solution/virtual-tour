<?php

namespace App\Models;

use App\Enums\ProspectSource;
use App\Enums\ProspectStage;
use App\Enums\TourPresence;
use App\Models\Concerns\HasPublicUlid;
use App\Support\PhoneNumber;
use Carbon\CarbonInterface;
use Database\Factories\ProspectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A business the agency wants to sell virtual tours to.
 *
 * @property int $id
 * @property string $ulid
 * @property int $workspace_id
 * @property int|null $assigned_to
 * @property int|null $client_id
 * @property string $name
 * @property string|null $category
 * @property string|null $contact_name
 * @property string|null $email
 * @property string $email_lookup_status
 * @property bool $email_lookup_empty
 * @property string|null $phone
 * @property string|null $phone_e164
 * @property string|null $website
 * @property string|null $address
 * @property string|null $city
 * @property string|null $country
 * @property string|null $maps_url
 * @property string|null $rating
 * @property int|null $reviews_count
 * @property TourPresence $tour_status
 * @property ProspectStage $stage
 * @property CarbonInterface|null $last_contacted_at
 * @property int|null $deal_value_cents
 * @property ProspectSource $source
 * @property string|null $source_ref
 * @property CarbonInterface|null $retrieved_at
 * @property string|null $notes
 * @property CarbonInterface|null $created_at
 * @property-read User|null $assignee
 * @property-read Client|null $client
 */
class Prospect extends Model
{
    /** @use HasFactory<ProspectFactory> */
    use HasFactory, HasPublicUlid;

    protected $fillable = [
        'name', 'category', 'contact_name', 'email', 'phone', 'website', 'address', 'city', 'country',
        'maps_url', 'rating', 'reviews_count', 'tour_status', 'stage', 'deal_value_cents', 'notes',
    ];

    protected static function booted(): void
    {
        static::saving(function (Prospect $prospect): void {
            if ($prospect->isDirty('phone') || ! $prospect->exists) {
                $prospect->phone_e164 = PhoneNumber::e164($prospect->phone);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tour_status' => TourPresence::class,
            'stage' => ProspectStage::class,
            'source' => ProspectSource::class,
            'rating' => 'decimal:1',
            'email_lookup_empty' => 'boolean',
            'retrieved_at' => 'datetime',
            'last_contacted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return HasMany<CrmActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class);
    }

    /**
     * @param  Builder<Prospect>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $inner) => $inner
            ->where('name', 'like', $like)
            ->orWhere('contact_name', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('phone', 'like', $like)
            ->orWhere('city', 'like', $like));
    }
}
