<?php

namespace App\Models;

use Database\Factories\ProviderEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A real call to a provider that failed because of credit, the key or a limit.
 *
 * @property int $id
 * @property string $provider
 * @property string $kind
 * @property string $message
 * @property string|null $source
 * @property int $occurrences
 * @property Carbon $occurred_at
 * @property Carbon|null $resolved_at
 */
#[Fillable(['provider', 'kind', 'message', 'source', 'occurrences', 'occurred_at', 'resolved_at'])]
class ProviderEvent extends Model
{
    /** @use HasFactory<ProviderEventFactory> */
    use HasFactory;

    public const CREDIT = 'credit';

    public const KEY = 'key';

    public const LIMIT = 'limit';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    /**
     * @param  Builder<ProviderEvent>  $query
     * @return Builder<ProviderEvent>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }
}
