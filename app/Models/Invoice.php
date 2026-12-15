<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Models\Concerns\HasPublicUlid;
use Carbon\CarbonInterface;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money an agency asks a client for.
 *
 * @property int $id
 * @property string $ulid
 * @property int $workspace_id
 * @property int $client_id
 * @property int|null $project_id
 * @property int|null $hosting_subscription_id
 * @property CarbonInterface|null $period_start
 * @property string $number
 * @property string $token
 * @property list<array{description: string, quantity: int, unit_cents: int}> $items
 * @property int $total_cents
 * @property string $currency
 * @property InvoiceStatus $status
 * @property CarbonInterface $due_on
 * @property CarbonInterface|null $sent_at
 * @property int $reminders_sent
 * @property CarbonInterface|null $reminded_at
 * @property CarbonInterface|null $paid_at
 * @property string|null $paid_method
 * @property string|null $notes
 * @property CarbonInterface|null $created_at
 * @property-read Workspace $workspace
 * @property-read Client $client
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory, HasPublicUlid;

    /** @var list<string> */
    public const PAYMENT_METHODS = ['bank_transfer', 'payment_link', 'cash', 'other'];

    protected $fillable = ['items', 'due_on', 'notes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'items' => 'array',
            'status' => InvoiceStatus::class,
            'period_start' => 'date',
            'due_on' => 'date',
            'sent_at' => 'datetime',
            'reminded_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function isOverdue(): bool
    {
        return $this->status === InvoiceStatus::Open && $this->due_on->lt(today());
    }

    public function publicUrl(): string
    {
        return route('invoices.public', $this->token);
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'id' => $this->ulid,
            'number' => $this->number,
            'total_cents' => $this->total_cents,
            'currency' => $this->currency,
            'status' => $this->isOverdue() ? 'overdue' : $this->status->value,
            'due_on' => $this->due_on->toDateString(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'paid_method' => $this->paid_method,
            'description' => $this->items[0]['description'] ?? '',
            'url' => $this->publicUrl(),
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
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<HostingSubscription, $this>
     */
    public function hosting(): BelongsTo
    {
        return $this->belongsTo(HostingSubscription::class, 'hosting_subscription_id');
    }
}
