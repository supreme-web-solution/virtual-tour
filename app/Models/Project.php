<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A piece of client work, from deposit to delivery.
 *
 * @property int $id
 * @property string $ulid
 * @property int $workspace_id
 * @property int $client_id
 * @property int|null $property_id
 * @property int|null $proposal_id
 * @property int|null $assignee_id
 * @property string $title
 * @property ProjectStatus $status
 * @property CarbonInterface|null $due_date
 * @property list<array{label: string, url: string|null, done: bool}>|null $deliverables
 * @property string|null $notes
 * @property CarbonInterface|null $review_requested_at
 * @property CarbonInterface|null $approved_at
 * @property string|null $approved_by
 * @property CarbonInterface|null $delivered_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, HasPublicUlid;

    protected $fillable = ['title', 'property_id', 'assignee_id', 'due_date', 'deliverables', 'notes'];

    protected $attributes = [
        'status' => 'awaiting_assets',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'due_date' => 'date',
            'deliverables' => 'array',
            'review_requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'delivered_at' => 'datetime',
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
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Proposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return HasMany<ProjectMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ProjectMessage::class);
    }
}
