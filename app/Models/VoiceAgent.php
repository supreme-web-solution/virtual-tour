<?php

namespace App\Models;

use Database\Factories\VoiceAgentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property int $workspace_id
 * @property string $name
 * @property string $business_name
 * @property string $template
 * @property string|null $objective
 * @property string|null $voice_id
 * @property string $language
 * @property string $personality
 * @property string $speaking_speed
 * @property string|null $opening_line
 * @property array<string, string|null>|null $knowledge
 * @property list<string>|null $qualification_questions
 * @property string|null $restrictions
 * @property string|null $transfer_number
 * @property bool $send_preview_email
 * @property string $status
 * @property int $version
 * @property string|null $provider_llm_id
 * @property string|null $provider_agent_id
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read VoiceAgentVersion|null $latestVersion
 */
class VoiceAgent extends Model
{
    /** @use HasFactory<VoiceAgentFactory> */
    use HasFactory;

    /** Deleted agents are only kept so past calls and campaigns can still name them. */
    public const STATUS_DELETED = 'deleted';

    /** An agent cannot be deleted while a campaign in one of these states uses it. */
    public const BLOCKING_CAMPAIGN_STATUSES = ['draft', 'running', 'paused'];

    /** The settings captured each time an agent is published. */
    public const PUBLISHED_FIELDS = [
        'name', 'business_name', 'template', 'objective', 'voice_id', 'language', 'personality',
        'speaking_speed', 'opening_line', 'knowledge', 'qualification_questions', 'restrictions', 'transfer_number',
        'send_preview_email',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'knowledge' => 'array',
            'qualification_questions' => 'array',
            'send_preview_email' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /** @return HasMany<VoiceAgentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(VoiceAgentVersion::class, 'agent_id');
    }

    /** @return HasOne<VoiceAgentVersion, $this> */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(VoiceAgentVersion::class, 'agent_id')->ofMany('version', 'max');
    }

    /** True when a live agent was edited and the edits have not been published yet. */
    public function hasUnpublishedChanges(): bool
    {
        $published = $this->latestVersion?->snapshot;

        // Loose comparison: the saved order of knowledge entries does not matter.
        return $this->status === 'published' && is_array($published) && $published != $this->only(self::PUBLISHED_FIELDS);
    }

    /** @return HasMany<VoiceCampaign, $this> */
    public function campaigns(): HasMany
    {
        return $this->hasMany(VoiceCampaign::class, 'agent_id');
    }
}
