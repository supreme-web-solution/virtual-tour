<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $workspace_id
 * @property int|null $user_id
 * @property string $actor
 * @property string $action
 * @property string $severity
 * @property string|null $entity_type
 * @property int|null $entity_id
 * @property string $summary
 * @property array<string, mixed>|null $meta
 * @property string|null $ip
 * @property Carbon|null $created_at
 * @property-read User|null $user
 */
class VoiceAuditLog extends Model
{
    /** Failures recorded below error severity. */
    private const FAILURE_ACTIONS = ['number_connect_failed', 'stale_call_recovered'];

    protected $guarded = [];

    /**
     * What a workspace sees. Failures are the platform's to fix, so only its admins see them.
     *
     * @param  Builder<VoiceAuditLog>  $query
     */
    #[Scope]
    protected function forCustomers(Builder $query): void
    {
        $query->where('severity', '!=', 'error')->whereNotIn('action', self::FAILURE_ACTIONS);
    }

    /**
     * Everything left out of the workspace's view, for platform admins.
     *
     * @param  Builder<VoiceAuditLog>  $query
     */
    #[Scope]
    protected function failures(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('severity', 'error')->orWhereIn('action', self::FAILURE_ACTIONS));
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
