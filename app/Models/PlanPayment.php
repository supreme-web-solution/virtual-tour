<?php

namespace App\Models;

use App\Enums\PaymentProvider;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt by an agency to pay for a month of a Tourverse plan. Kept per
 * attempt so a second click can never lose track of money from the first.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int $plan_id
 * @property int|null $user_id
 * @property int|null $subscription_id
 * @property PaymentProvider $provider
 * @property string $reference
 * @property string|null $external_id
 * @property int $amount_cents
 * @property string $currency
 * @property int $trial_days
 * @property bool $is_free_trial
 * @property string $status pending, paid or failed
 * @property CarbonInterface|null $checked_at
 * @property CarbonInterface|null $paid_at
 * @property CarbonInterface|null $created_at
 * @property-read Workspace $workspace
 * @property-read Plan $plan
 * @property-read User|null $user
 * @property-read Subscription|null $subscription
 */
class PlanPayment extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => PaymentProvider::class,
            'is_free_trial' => 'boolean',
            'checked_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
