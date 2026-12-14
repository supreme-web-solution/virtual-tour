<?php

namespace App\Models;

use App\Enums\PackageBilling;
use App\Models\Concerns\HasPublicUlid;
use Database\Factories\ServicePackageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A priced virtual tour package an agency sells.
 *
 * @property int $id
 * @property string $ulid
 * @property int $workspace_id
 * @property string $name
 * @property string|null $description
 * @property int $price_cents
 * @property string $currency
 * @property PackageBilling $billing
 * @property int|null $scenes
 * @property bool $includes_hotspots
 * @property bool $includes_floor_plan
 * @property bool $includes_branding
 * @property int|null $delivery_days
 * @property int|null $hosting_months
 * @property list<array{name: string, price_cents: int}>|null $add_ons
 * @property bool $is_featured
 * @property bool $is_active
 * @property int $position
 */
class ServicePackage extends Model
{
    /** @use HasFactory<ServicePackageFactory> */
    use HasFactory, HasPublicUlid;

    protected $fillable = [
        'name', 'description', 'price_cents', 'currency', 'billing', 'scenes',
        'includes_hotspots', 'includes_floor_plan', 'includes_branding',
        'delivery_days', 'hosting_months', 'add_ons', 'is_featured', 'is_active', 'position',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing' => PackageBilling::class,
            'add_ons' => 'array',
            'includes_hotspots' => 'boolean',
            'includes_floor_plan' => 'boolean',
            'includes_branding' => 'boolean',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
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
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'description' => $this->description,
            'price_cents' => $this->price_cents,
            'currency' => $this->currency,
            'billing' => $this->billing->value,
            'billing_label' => $this->billing->label(),
            'scenes' => $this->scenes,
            'includes_hotspots' => $this->includes_hotspots,
            'includes_floor_plan' => $this->includes_floor_plan,
            'includes_branding' => $this->includes_branding,
            'delivery_days' => $this->delivery_days,
            'hosting_months' => $this->hosting_months,
            'add_ons' => $this->add_ons ?? [],
            'is_featured' => $this->is_featured,
            'is_active' => $this->is_active,
        ];
    }
}
