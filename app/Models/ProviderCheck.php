<?php

namespace App\Models;

use Database\Factories\ProviderCheckFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The latest result of testing one provider's key, and its balance when the provider shares one.
 *
 * @property int $id
 * @property string $provider
 * @property string $state
 * @property string|null $message
 * @property string|null $balance_label
 * @property float|null $usage_percent
 * @property Carbon|null $checked_at
 */
#[Fillable(['provider', 'state', 'message', 'balance_label', 'usage_percent', 'checked_at'])]
class ProviderCheck extends Model
{
    /** @use HasFactory<ProviderCheckFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['usage_percent' => 'float', 'checked_at' => 'datetime'];
    }
}
