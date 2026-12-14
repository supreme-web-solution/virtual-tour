<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * A business the agency works for.
 *
 * @property int $id
 * @property string $ulid
 * @property int $workspace_id
 * @property string $name
 * @property string|null $category
 * @property string|null $contact_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $address
 * @property string|null $city
 * @property string|null $country
 * @property string|null $notes
 * @property string|null $portal_token
 * @property CarbonInterface|null $portal_viewed_at
 * @property CarbonInterface|null $created_at
 */
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, HasPublicUlid;

    /**
     * Contact fields shared with prospects.
     *
     * @var list<string>
     */
    public const CONTACT_FIELDS = ['name', 'category', 'contact_name', 'email', 'phone', 'website', 'address', 'city', 'country', 'notes'];

    protected $fillable = self::CONTACT_FIELDS;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['portal_viewed_at' => 'datetime'];
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Give the client a portal link if they don't have one.
     */
    public function ensurePortal(): void
    {
        if ($this->portal_token === null) {
            $this->forceFill(['portal_token' => Str::random(40)])->save();
        }
    }

    /**
     * The client's private portal address, or null when it is switched off.
     */
    public function portalUrl(): ?string
    {
        return $this->portal_token ? route('portal.show', $this->portal_token) : null;
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return HasMany<Property, $this>
     */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    /**
     * @return HasMany<CrmActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class);
    }

    /**
     * The prospect this client was won from, if any.
     *
     * @return HasOne<Prospect, $this>
     */
    public function prospect(): HasOne
    {
        return $this->hasOne(Prospect::class);
    }
}
