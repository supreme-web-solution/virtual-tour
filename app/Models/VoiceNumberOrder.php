<?php

namespace App\Models;

use Database\Factories\VoiceNumberOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A number requested in a country that asks for identity documents first.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int|null $user_id
 * @property string $country
 * @property string $number_type
 * @property string $intent_id
 * @property string $verification_url
 * @property Carbon|null $expires_at
 * @property string $status
 * @property string|null $zernio_number_id
 * @property string|null $e164
 * @property string|null $id_check_url
 * @property string|null $note
 * @property Carbon|null $created_at
 */
class VoiceNumberOrder extends Model
{
    /** @use HasFactory<VoiceNumberOrderFactory> */
    use HasFactory;

    public const AWAITING_DOCUMENTS = 'awaiting_documents';

    public const IN_REVIEW = 'in_review';

    public const ACTION_NEEDED = 'action_needed';

    public const DECLINED = 'declined';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    /** The number arrived and moved to the workspace's phone numbers. */
    public const READY = 'ready';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Orders that will still turn into a number, so they count toward the workspace's limit.
     *
     * @param  Builder<VoiceNumberOrder>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereIn('status', [self::IN_REVIEW, self::ACTION_NEEDED])
            ->orWhere(fn (Builder $q) => $q->where('status', self::AWAITING_DOCUMENTS)->where('expires_at', '>', now())));
    }

    /**
     * Orders worth asking the carrier about. A declined, expired or dismissed one is still
     * watched for a while: it can be resubmitted, or its documents sent just before.
     *
     * @param  Builder<VoiceNumberOrder>  $query
     */
    #[Scope]
    protected function watched(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereIn('status', [self::AWAITING_DOCUMENTS, self::IN_REVIEW, self::ACTION_NEEDED])
            ->orWhere(fn (Builder $q) => $q
                ->whereIn('status', [self::DECLINED, self::EXPIRED, self::CANCELLED])
                ->where('created_at', '>', now()->subDays(30))));
    }
}
