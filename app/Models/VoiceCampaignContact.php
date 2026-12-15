<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $campaign_id
 * @property int $contact_id
 * @property string $status
 * @property int $attempts
 * @property string|null $last_outcome
 * @property string|null $skip_reason
 * @property Carbon|null $next_attempt_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read VoiceCampaign|null $campaign
 * @property-read VoiceContact|null $contact
 */
class VoiceCampaignContact extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'next_attempt_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<VoiceCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(VoiceCampaign::class, 'campaign_id');
    }

    /** @return BelongsTo<VoiceContact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(VoiceContact::class, 'contact_id');
    }
}
