<?php

namespace App\Models;

use App\Enums\PaymentProvider;
use Database\Factories\PaymentAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An agency's own account with a payment provider. Money goes straight to it.
 *
 * @property int $id
 * @property int $workspace_id
 * @property PaymentProvider $provider
 * @property array<string, string> $credentials
 * @property string $webhook_key
 * @property bool $enabled
 */
class PaymentAccount extends Model
{
    /** @use HasFactory<PaymentAccountFactory> */
    use HasFactory;

    protected $fillable = ['provider', 'credentials', 'enabled'];

    protected $hidden = ['credentials', 'webhook_key'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => PaymentProvider::class,
            'credentials' => 'encrypted:array',
            'enabled' => 'boolean',
        ];
    }

    public function credential(string $name): string
    {
        return (string) ($this->credentials[$name] ?? '');
    }

    /**
     * Whether the key moves real money, so the screens can say when it does not.
     */
    public function isTestMode(): bool
    {
        return $this->provider === PaymentProvider::PayPal
            ? $this->credential('mode') === 'sandbox'
            : str_contains($this->credential('secret_key'), '_test_');
    }

    /**
     * The end of the main key, enough to recognise which one is connected.
     */
    public function hint(): string
    {
        return '••••'.substr($this->credential($this->provider === PaymentProvider::PayPal ? 'client_id' : 'secret_key'), -4);
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
