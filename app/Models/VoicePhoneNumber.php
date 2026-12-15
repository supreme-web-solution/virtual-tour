<?php

namespace App\Models;

use Database\Factories\VoicePhoneNumberFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $workspace_id
 * @property string $e164
 * @property string|null $label
 * @property string|null $forward_to
 * @property string|null $country
 * @property string|null $zernio_number_id
 * @property string|null $zernio_trunk_id
 * @property string $status
 * @property bool $shared
 * @property int|null $daily_call_limit
 * @property string|null $last_error
 * @property Carbon|null $fee_charged_at
 * @property Carbon|null $created_at
 */
class VoicePhoneNumber extends Model
{
    /** @use HasFactory<VoicePhoneNumberFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fee_charged_at' => 'datetime',
            'shared' => 'boolean',
            'daily_call_limit' => 'integer',
        ];
    }

    /**
     * Numbers the platform owner set up for every workspace to call from.
     *
     * @param  Builder<VoicePhoneNumber>  $query
     */
    #[Scope]
    protected function shared(Builder $query): void
    {
        $query->where('shared', true);
    }

    /**
     * Numbers a workspace set up for itself.
     *
     * @param  Builder<VoicePhoneNumber>  $query
     */
    #[Scope]
    protected function ownedBy(Builder $query, int $workspaceId): void
    {
        $query->where('shared', false)->where('workspace_id', $workspaceId);
    }

    /**
     * The numbers a workspace calls from right now: the admin's shared numbers while shared
     * numbers are on, otherwise its own.
     *
     * @param  Builder<VoicePhoneNumber>  $query
     */
    #[Scope]
    protected function availableTo(Builder $query, int $workspaceId): void
    {
        if (config('ai_calling.numbers.shared_mode')) {
            $query->shared();

            return;
        }

        $query->ownedBy($workspaceId);
    }
}
