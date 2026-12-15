<?php

namespace App\Models;

use Database\Factories\VoiceContactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A phone number a workspace can call, tied to the prospect it came from.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int|null $prospect_id
 * @property string|null $name
 * @property string $phone_e164
 * @property bool $do_not_call
 * @property string $consent_status none|granted|withdrawn
 * @property string|null $consent_basis
 * @property string|null $consent_evidence
 * @property Carbon|null $consent_recorded_at
 * @property int|null $consent_recorded_by
 * @property-read Prospect|null $prospect
 */
class VoiceContact extends Model
{
    /** @use HasFactory<VoiceContactFactory> */
    use HasFactory;

    public const CONSENT_NONE = 'none';

    public const CONSENT_GRANTED = 'granted';

    public const CONSENT_WITHDRAWN = 'withdrawn';

    /** How the person agreed. Each basis needs evidence stored with it. */
    public const CONSENT_BASES = ['written_form', 'web_form', 'verbal_recorded', 'existing_customer', 'other'];

    protected $guarded = [];

    protected $attributes = ['consent_status' => self::CONSENT_NONE];

    protected function casts(): array
    {
        return [
            'do_not_call' => 'boolean',
            'consent_recorded_at' => 'datetime',
        ];
    }

    public function hasConsent(): bool
    {
        return $this->consent_status === self::CONSENT_GRANTED;
    }

    /** @return BelongsTo<Prospect, $this> */
    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    /** @return HasMany<VoiceCallSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(VoiceCallSession::class, 'contact_id');
    }
}
