<?php

namespace App\Models;

use App\Enums\PaymentProvider;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt by a client to pay an invoice online. Kept per attempt so a
 * second click can never lose track of money from the first.
 *
 * @property int $id
 * @property int $invoice_id
 * @property int|null $payment_account_id
 * @property PaymentProvider $provider
 * @property string $reference
 * @property string|null $external_id
 * @property int $amount_cents
 * @property string $currency
 * @property string $status pending, paid or failed
 * @property CarbonInterface|null $checked_at
 * @property CarbonInterface|null $paid_at
 * @property-read Invoice $invoice
 * @property-read PaymentAccount|null $account
 */
class InvoicePayment extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => PaymentProvider::class,
            'checked_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<PaymentAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class, 'payment_account_id');
    }
}
