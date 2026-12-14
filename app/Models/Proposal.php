<?php

namespace App\Models;

use App\Enums\ProposalStatus;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Database\Factories\ProposalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A priced offer an agency sends a prospect or client, answered from a
 * public link.
 *
 * @property int $id
 * @property string $ulid
 * @property string $token
 * @property int $workspace_id
 * @property int|null $user_id
 * @property int|null $prospect_id
 * @property int|null $client_id
 * @property int|null $service_package_id
 * @property string $title
 * @property string|null $recipient_name
 * @property string|null $recipient_email
 * @property array{overview: string, solution: string, scope: list<string>, deliverables: list<string>, timeline: string, payment_terms: string, terms: string} $content
 * @property list<array{name: string, description: string|null, price_cents: int}> $items
 * @property string $currency
 * @property int $total_cents
 * @property ProposalStatus $status
 * @property CarbonInterface|null $valid_until
 * @property CarbonInterface|null $sent_at
 * @property CarbonInterface|null $first_viewed_at
 * @property CarbonInterface|null $last_viewed_at
 * @property int $view_count
 * @property CarbonInterface|null $responded_at
 * @property string|null $accepted_by
 * @property string|null $decline_reason
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Proposal extends Model
{
    /** @use HasFactory<ProposalFactory> */
    use HasFactory, HasPublicUlid;

    /**
     * The text sections every proposal has, in reading order.
     *
     * @var array{overview: string, solution: string, scope: list<string>, deliverables: list<string>, timeline: string, payment_terms: string, terms: string}
     */
    public const EMPTY_CONTENT = [
        'overview' => '',
        'solution' => '',
        'scope' => [],
        'deliverables' => [],
        'timeline' => '',
        'payment_terms' => '',
        'terms' => '',
    ];

    protected $fillable = [
        'title', 'recipient_name', 'recipient_email', 'content', 'items', 'currency', 'valid_until', 'service_package_id',
    ];

    protected $attributes = [
        'status' => 'draft',
        'view_count' => 0,
        'total_cents' => 0,
    ];

    protected static function booted(): void
    {
        static::creating(function (Proposal $proposal): void {
            $proposal->token ??= Str::random(40);
        });

        static::saving(function (Proposal $proposal): void {
            $proposal->total_cents = array_sum(array_map(fn (array $item): int => (int) $item['price_cents'], $proposal->items ?? []));
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content' => 'array',
            'items' => 'array',
            'status' => ProposalStatus::class,
            'valid_until' => 'date',
            'sent_at' => 'datetime',
            'first_viewed_at' => 'datetime',
            'last_viewed_at' => 'datetime',
            'responded_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Prospect, $this>
     */
    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<ServicePackage, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class, 'service_package_id');
    }

    /**
     * The status as the business sees it: an unanswered proposal past its
     * date has expired.
     */
    public function currentStatus(): ProposalStatus
    {
        if ($this->status->isOpen() && $this->valid_until !== null && $this->valid_until->endOfDay()->isPast()) {
            return ProposalStatus::Expired;
        }

        return $this->status;
    }

    /**
     * The business can still accept or decline it.
     */
    public function isAnswerable(): bool
    {
        return $this->currentStatus()->isOpen();
    }

    /**
     * Who the proposal is for: the client if there is one, otherwise the prospect.
     */
    public function subject(): Prospect|Client|null
    {
        return $this->client ?? $this->prospect;
    }

    public function publicUrl(): string
    {
        return route('proposals.public', $this->token);
    }

    /**
     * Content with every section present, whatever was stored.
     *
     * @return array{overview: string, solution: string, scope: list<string>, deliverables: list<string>, timeline: string, payment_terms: string, terms: string}
     */
    public function sections(): array
    {
        /** @var array{overview: string, solution: string, scope: list<string>, deliverables: list<string>, timeline: string, payment_terms: string, terms: string} */
        return array_replace(self::EMPTY_CONTENT, array_intersect_key($this->content ?? [], self::EMPTY_CONTENT));
    }

    /**
     * The proposal as the document shows it, to the agency and the business.
     *
     * @return array<string, mixed>
     */
    public function toDocument(): array
    {
        return [
            'title' => $this->title,
            'recipient_name' => $this->recipient_name,
            'business' => $this->subject()?->name,
            'content' => $this->sections(),
            'items' => $this->items ?? [],
            'currency' => $this->currency,
            'total_cents' => $this->total_cents,
            'valid_until' => $this->valid_until?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
