<?php

namespace App\Models;

use App\Enums\HostingStatus;
use App\Enums\PackageBilling;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Database\Factories\HostingSubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something a client pays for every month or year, usually keeping their
 * tour online.
 *
 * @property int $id
 * @property string $ulid
 * @property int $workspace_id
 * @property int $client_id
 * @property int|null $virtual_tour_id
 * @property int|null $service_package_id
 * @property string $name
 * @property int $price_cents
 * @property string $currency
 * @property PackageBilling $billing
 * @property CarbonInterface $next_renewal_on
 * @property HostingStatus $status
 * @property-read Workspace $workspace
 * @property-read Client $client
 * @property-read VirtualTour|null $tour
 */
class HostingSubscription extends Model
{
    /** @use HasFactory<HostingSubscriptionFactory> */
    use HasFactory, HasPublicUlid;

    protected $fillable = ['name', 'price_cents', 'billing', 'next_renewal_on'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing' => PackageBilling::class,
            'status' => HostingStatus::class,
            'next_renewal_on' => 'date',
        ];
    }

    /**
     * The renewal date after the given one.
     */
    public function after(CarbonInterface $date): CarbonInterface
    {
        return $this->billing === PackageBilling::Yearly ? $date->copy()->addYearNoOverflow() : $date->copy()->addMonthNoOverflow();
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'price_cents' => $this->price_cents,
            'currency' => $this->currency,
            'billing' => $this->billing->value,
            'next_renewal_on' => $this->next_renewal_on->toDateString(),
            'status' => $this->status->value,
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
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<VirtualTour, $this>
     */
    public function tour(): BelongsTo
    {
        return $this->belongsTo(VirtualTour::class, 'virtual_tour_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
