<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Enums\OutreachChannel;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Database\Factories\CrmActivityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a prospect's or client's timeline: a note, a call, a message,
 * an email sent from Tourverse, a stage change or the win.
 *
 * @property int $id
 * @property string $ulid
 * @property int $workspace_id
 * @property int|null $user_id
 * @property int|null $prospect_id
 * @property int|null $client_id
 * @property ActivityType $type
 * @property OutreachChannel|null $channel
 * @property string|null $subject
 * @property string|null $body
 * @property array<string, mixed>|null $meta
 * @property CarbonInterface $occurred_at
 * @property CarbonInterface|null $created_at
 * @property-read User|null $user
 */
class CrmActivity extends Model
{
    /** @use HasFactory<CrmActivityFactory> */
    use HasFactory, HasPublicUlid;

    protected $fillable = ['type', 'channel', 'subject', 'body', 'meta', 'occurred_at'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'channel' => OutreachChannel::class,
            'meta' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Prospect, $this>
     */
    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function present(?User $viewer = null): array
    {
        return [
            'id' => $this->ulid,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'channel' => $this->channel?->value,
            'channel_label' => $this->channel?->label(),
            'subject' => $this->subject,
            'body' => $this->body,
            'meta' => $this->meta ?? (object) [],
            'user' => $this->user?->name,
            'mine' => $viewer !== null && $this->user_id === $viewer->id,
            'occurred_at' => $this->occurred_at->toIso8601String(),
        ];
    }
}
