<?php

namespace App\Models;

use Database\Factories\VoiceCampaignFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property int $workspace_id
 * @property int $agent_id
 * @property int|null $phone_number_id
 * @property string $name
 * @property string $status
 * @property string $timezone
 * @property string $calling_hours_start
 * @property string $calling_hours_end
 * @property list<int>|null $calling_days
 * @property int $max_concurrent
 * @property int $daily_call_limit
 * @property int $max_attempts
 * @property int $retry_interval_minutes
 * @property int $max_call_seconds
 * @property Carbon|null $starts_at
 * @property-read VoiceAgent|null $agent
 * @property-read VoicePhoneNumber|null $phoneNumber
 */
class VoiceCampaign extends Model
{
    /** @use HasFactory<VoiceCampaignFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'calling_days' => 'array',
            'starts_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<VoiceAgent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(VoiceAgent::class, 'agent_id');
    }

    /** @return BelongsTo<VoicePhoneNumber, $this> */
    public function phoneNumber(): BelongsTo
    {
        return $this->belongsTo(VoicePhoneNumber::class, 'phone_number_id');
    }

    /** @return HasMany<VoiceCampaignContact, $this> */
    public function campaignContacts(): HasMany
    {
        return $this->hasMany(VoiceCampaignContact::class, 'campaign_id');
    }

    /** @return HasMany<VoiceCallSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(VoiceCallSession::class, 'campaign_id');
    }
}
