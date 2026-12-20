<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Database\Factories\ProspectSearchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A business search ("hotels in Austin"). Results are kept on the search so
 * the agency can review them and add the ones it wants as prospects.
 *
 * @property int $id
 * @property string $ulid
 * @property int $workspace_id
 * @property int|null $user_id
 * @property string|null $category
 * @property string|null $keyword
 * @property string $location
 * @property array{max_results?: int, min_rating?: float|null, min_reviews?: int|null, website?: string, contact?: string, stage?: string, people_per_company?: int, terms?: list<array{keyword: string, category: string|null}>, step?: int, radius_miles?: int, near?: string|null, centre?: array{lat: float, lng: float}}|null $filters
 * @property string $provider
 * @property string|null $provider_job_id
 * @property string $status
 * @property list<array<string, mixed>>|null $results
 * @property int $results_count
 * @property int $added_count
 * @property string|null $error
 * @property CarbonInterface|null $completed_at
 * @property CarbonInterface|null $created_at
 * @property-read User|null $user
 */
class ProspectSearch extends Model
{
    /** @use HasFactory<ProspectSearchFactory> */
    use HasFactory, HasPublicUlid;

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected $fillable = ['category', 'keyword', 'location', 'filters', 'provider', 'status'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'results' => 'array',
            'completed_at' => 'datetime',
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
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function isPending(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }
}
