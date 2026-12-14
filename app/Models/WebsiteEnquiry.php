<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Database\Factories\WebsiteEnquiryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contact message or tour booking request from an agency website.
 *
 * @property int $id
 * @property string $ulid
 * @property int $workspace_id
 * @property string $kind
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $company
 * @property string|null $business_type
 * @property string|null $location
 * @property CarbonInterface|null $preferred_date
 * @property string|null $message
 * @property CarbonInterface|null $read_at
 * @property CarbonInterface|null $created_at
 */
class WebsiteEnquiry extends Model
{
    /** @use HasFactory<WebsiteEnquiryFactory> */
    use HasFactory, HasPublicUlid;

    public const KINDS = ['contact', 'booking'];

    protected $fillable = ['kind', 'name', 'email', 'phone', 'company', 'business_type', 'location', 'preferred_date', 'message', 'read_at'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['preferred_date' => 'date', 'read_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
