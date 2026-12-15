<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workspace_id
 * @property int|null $campaign_id
 * @property int|null $campaign_contact_id
 * @property int|null $contact_id
 * @property int|null $agent_id
 * @property int|null $agent_version
 * @property int|null $started_by_user_id
 * @property string $idempotency_key
 * @property string $provider
 * @property string|null $provider_call_id
 * @property string $from_number
 * @property string $to_number
 * @property string $status
 * @property string|null $outcome
 * @property string|null $disconnection_reason
 * @property int $attempt_number
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $started_at
 * @property Carbon|null $ended_at
 * @property int|null $duration_seconds
 * @property string|null $transcript
 * @property string|null $summary
 * @property int|null $interest_score
 * @property array<string, mixed>|null $analysis
 * @property array<string, mixed>|null $followups
 * @property string|null $recording_url
 * @property string|float|null $provider_cost_cents
 * @property string|float|null $credits_charged
 * @property string|float|null $carrier_cents_per_minute
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read VoiceCampaign|null $campaign
 * @property-read VoiceCampaignContact|null $campaignContact
 * @property-read VoiceContact|null $contact
 * @property-read VoiceAgent|null $agent
 */
class VoiceCallSession extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'analysis' => 'array',
            'followups' => 'array',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public const ACTIVE_STATUSES = ['queued', 'dialing', 'ongoing'];

    /** Starts the key of a call someone placed to hear an agent, outside any campaign. */
    public const TEST_KEY_PREFIX = 'test-';

    /**
     * Leaves out calls that were cancelled before anyone's phone could ring.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCountsAsCall(Builder $query): void
    {
        $query->where('status', '!=', 'skipped')
            ->where(fn (Builder $q) => $q->whereNull('error')->orWhere('error', '!=', 'never_dispatched'));
    }

    public function isTest(): bool
    {
        return str_starts_with((string) $this->idempotency_key, self::TEST_KEY_PREFIX);
    }

    /** Who should hear about this call: the campaign owner, or whoever placed the test call. */
    public function ownerId(): ?int
    {
        $id = $this->campaign->user_id ?? $this->started_by_user_id;

        return $id ? (int) $id : null;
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

    /** @return BelongsTo<VoiceCampaignContact, $this> */
    public function campaignContact(): BelongsTo
    {
        return $this->belongsTo(VoiceCampaignContact::class, 'campaign_contact_id');
    }

    /** @return BelongsTo<VoiceAgent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(VoiceAgent::class, 'agent_id');
    }
}
