<?php

namespace App\Services\Voice;

use App\Models\VoiceNumberOrder;
use App\Models\VoicePhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Numbers in countries that ask for identity documents (the UK, Australia, much of Europe).
 * The customer sends documents on the carrier's verification page, the carrier reviews them
 * and assigns a number, and that number is then connected like any other.
 */
class VoiceNumberOrderService
{
    /** Marks a number as ordered for one workspace; see VoiceNumberService. */
    public const INTENT_PREFIX = 'mapmatic-kyc-t';

    public function __construct(
        private readonly ZernioVoiceClient $zernio,
        private readonly VoiceNumberService $numbers,
        private readonly VoiceAudit $audit,
    ) {}

    /** The order whose verification page the customer should be sent to. */
    public function start(int $workspaceId, ?int $userId, string $country, string $type, string $returnUrl): VoiceNumberOrder
    {
        $country = strtoupper($country);
        if (! config('ai_calling.numbers.allow_purchase')) {
            throw new NumberSetupException('Getting new numbers is not enabled. Pick one from the list or contact support.');
        }
        if (($this->zernio->numberRules()[$country][$type] ?? false) !== true) {
            throw new NumberSetupException('That kind of number is not available in this country.');
        }

        rescue(fn () => $this->sync($workspaceId));

        // An unused page is handed out again rather than starting a second order.
        $unused = VoiceNumberOrder::query()->where('workspace_id', $workspaceId)->where('country', $country)->where('number_type', $type)
            ->where('status', VoiceNumberOrder::AWAITING_DOCUMENTS)->where('expires_at', '>', now()->addHour())
            ->latest('id')->first();
        if ($unused) {
            return $unused;
        }

        $this->numbers->assertCanAdd($workspaceId);

        $intent = self::INTENT_PREFIX.$workspaceId.'-'.Str::lower((string) Str::ulid());
        $link = $this->zernio->createVerificationLink($country, $type, $intent, $returnUrl);

        return VoiceNumberOrder::query()->create([
            'workspace_id' => $workspaceId,
            'user_id' => $userId,
            'country' => $country,
            'number_type' => $type,
            'intent_id' => $intent,
            'verification_url' => $link['url'],
            'expires_at' => $link['expires_at'] ?? now()->addDays(7),
            'status' => VoiceNumberOrder::AWAITING_DOCUMENTS,
        ]);
    }

    /** Take an order off the list. One already under review belongs to the carrier and stays. */
    public function cancel(VoiceNumberOrder $order): void
    {
        if (in_array($order->status, [VoiceNumberOrder::IN_REVIEW, VoiceNumberOrder::ACTION_NEEDED], true)) {
            throw new NumberSetupException('Your documents are already being reviewed. Contact support to cancel this number.');
        }

        $order->update(['status' => VoiceNumberOrder::CANCELLED]);
    }

    /**
     * Bring orders up to date and connect any number that has been approved.
     *
     * @return int numbers that arrived
     */
    public function sync(?int $workspaceId = null): int
    {
        $waiting = fn () => VoiceNumberOrder::query()->watched()->when($workspaceId, fn ($q) => $q->where('workspace_id', $workspaceId));
        if (! $this->zernio->configured() || ! $waiting()->exists()) {
            return 0;
        }

        // One run at a time: connecting a number twice would set it up twice at the carrier.
        return (int) Cache::lock('ai_calling.number_orders', 120)->get(function () use ($waiting) {
            $found = $this->zernio->numbersByIntent();

            return $waiting()->get()->filter(fn (VoiceNumberOrder $order) => $this->apply($order, $found[$order->intent_id] ?? null))->count();
        });
    }

    /**
     * @param  array{id: string, e164: ?string, status: string, id_check_url: ?string, action_needed: bool, comment: ?string, decline_reason: ?string}|null  $number
     * @return bool whether the number arrived
     */
    private function apply(VoiceNumberOrder $order, ?array $number): bool
    {
        if ($number === null) {
            if ($order->status === VoiceNumberOrder::AWAITING_DOCUMENTS && $order->expires_at?->isPast()) {
                $order->update(['status' => VoiceNumberOrder::EXPIRED]);
            }

            return false;
        }

        $order->fill(['zernio_number_id' => $number['id'], 'e164' => $number['e164'], 'id_check_url' => $number['id_check_url']]);

        if ($number['status'] === 'active' && $number['e164'] !== null) {
            $this->connect($order, $number['e164'], $number['id']);

            return true;
        }

        $declined = in_array($number['status'], ['regulatory_declined', 'suspended', 'releasing', 'released'], true);
        // Dismissed by the customer: a refusal is no longer news.
        if ($declined && $order->status === VoiceNumberOrder::CANCELLED) {
            return false;
        }

        $status = match (true) {
            $declined => VoiceNumberOrder::DECLINED,
            $number['action_needed'] => VoiceNumberOrder::ACTION_NEEDED,
            default => VoiceNumberOrder::IN_REVIEW,
        };
        $changed = $order->status !== $status;
        $order->fill(['status' => $status, 'note' => $this->customerNote($declined ? $number['decline_reason'] : $number['comment'])])->save();

        if ($changed) {
            $this->record($order, 'number_check_'.$status, match ($status) {
                VoiceNumberOrder::DECLINED => "The identity check for a {$order->country} number was declined",
                VoiceNumberOrder::ACTION_NEEDED => "The identity check for a {$order->country} number needs more information",
                default => "Documents for a {$order->country} number are being reviewed",
            }, $status === VoiceNumberOrder::IN_REVIEW ? 'info' : 'warning');
        }

        return false;
    }

    /** The reviewer's words help fix the paperwork, unless they name our suppliers. */
    private function customerNote(?string $comment): ?string
    {
        if ($comment === null || preg_match('/zernio|telnyx|retell/i', $comment)) {
            return null;
        }

        return mb_substr($comment, 0, 300);
    }

    private function connect(VoiceNumberOrder $order, string $e164, string $numberId): void
    {
        // Saved first: if setting it up fails, it is offered to this workspace to try again.
        $order->fill(['status' => VoiceNumberOrder::READY, 'note' => null])->save();

        if (VoicePhoneNumber::query()->where('e164', $e164)->exists()) {
            return;
        }

        try {
            $this->numbers->connect((int) $order->workspace_id, $e164, $numberId);
            $this->record($order, 'number_connected', "Number {$e164} is ready");
        } catch (Throwable $e) {
            report($e);
            $this->record($order, 'number_connect_failed', "Setting up {$e164} failed", 'error', ['error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    /** @param  array<string, mixed>  $meta */
    private function record(VoiceNumberOrder $order, string $action, string $summary, string $severity = 'info', array $meta = []): void
    {
        $this->audit->system((int) $order->workspace_id, $action, $summary, 'voice_number_order', $order->id, $meta, $severity);
    }
}
