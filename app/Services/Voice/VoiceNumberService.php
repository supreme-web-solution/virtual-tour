<?php

namespace App\Services\Voice;

use App\Models\VoiceAgent;
use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoiceNumberOrder;
use App\Models\VoicePhoneNumber;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;
use Throwable;

/**
 * Connects a Zernio phone number to Retell:
 * create SIP trunk (inbound host = Retell) -> attach the number -> import it into Retell
 * using Zernio's termination URI and digest credentials.
 *
 * Numbers come in two kinds: a workspace's own numbers, and shared numbers the platform admin sets
 * up for every workspace while shared numbers are on. Customers cannot buy or add numbers then.
 */
class VoiceNumberService
{
    /** Marks a number as bought outright for one workspace. */
    private const PURCHASE_PREFIX = 'mapmatic-team';

    /** Marks a number the platform admin bought for every workspace. */
    private const SHARED_PREFIX = 'mapmatic-shared-';

    public function __construct(
        private readonly ZernioVoiceClient $zernio,
        private readonly VoiceProviderInterface $provider,
    ) {}

    /**
     * Free numbers this customer can pick (this app's, not used or claimed by another workspace).
     * None while shared numbers are on: the platform provides them.
     *
     * @return list<array{e164: string, country: string}>
     */
    public function freeNumbers(int $workspaceId): array
    {
        if (config('ai_calling.numbers.shared_mode')) {
            return [];
        }

        $this->requireConfigured();
        // A number another workspace paid for stays theirs, even while its setup has failed.
        $taken = VoicePhoneNumber::query()
            ->where(fn ($q) => $q->whereIn('status', ['active', 'connecting'])->orWhere('workspace_id', '!=', $workspaceId)->orWhereNull('workspace_id'))
            ->pluck('e164')->all();

        return array_values(collect($this->appNumbers($workspaceId))
            ->reject(fn ($n) => in_array($n['e164'], $taken, true))
            ->map(fn ($n) => ['e164' => $n['e164'], 'country' => $n['country']])
            ->all());
    }

    /** Connect a free number; the carrier ID is looked up automatically. */
    public function connectFree(int $workspaceId, string $e164, ?string $label = null): VoicePhoneNumber
    {
        $this->assertCustomersCanAddNumbers();
        $this->requireConfigured();
        $this->assertCanAdd($workspaceId, $e164);

        $match = collect($this->appNumbers($workspaceId))->firstWhere('e164', $e164);
        if (! $match) {
            throw new NumberSetupException('That number is not available. Pick one from the list.');
        }

        return $this->connect($workspaceId, $e164, $match['id'], $label);
    }

    /**
     * Numbers in the carrier account that are not set up in the app yet, for the admin to add as shared.
     *
     * @return list<array{e164: string, country: string}>
     */
    public function sharedFree(): array
    {
        $this->requireConfigured();
        $taken = VoicePhoneNumber::query()->pluck('e164')->all();

        return array_values(collect($this->appNumbers(null))
            ->reject(fn ($n) => in_array($n['e164'], $taken, true))
            ->map(fn ($n) => ['e164' => $n['e164'], 'country' => $n['country']])
            ->all());
    }

    /**
     * The platform admin sets up a number that is already in the carrier account, for every workspace.
     */
    public function connectShared(string $e164, ?string $label = null): VoicePhoneNumber
    {
        $this->requireConfigured();
        $this->assertSharedCanAdd($e164);

        $match = collect($this->appNumbers(null))->firstWhere('e164', $e164);
        if (! $match) {
            throw new NumberSetupException('That number is not available. Pick one from the list.');
        }

        return $this->connect(null, $e164, $match['id'], $label, null, true);
    }

    /** @return list<array{e164: string, locality: ?string}> */
    public function search(string $country, ?string $areaCode): array
    {
        $this->requireConfigured();

        return $this->zernio->searchAvailable($country, $areaCode);
    }

    /**
     * Get a brand-new number, then connect it.
     *
     * @param  bool  $another  confirmed after the carrier reported a purchase minutes earlier
     */
    public function buyAndConnect(int $workspaceId, string $e164, string $country, ?string $label = null, bool $another = false): VoicePhoneNumber
    {
        $this->assertCustomersCanAddNumbers();
        $this->requireConfigured();
        if (! config('ai_calling.numbers.allow_purchase')) {
            throw new NumberSetupException('Getting new numbers is not enabled. Pick one from the list or contact support.');
        }
        $this->assertCanAdd($workspaceId, $e164);

        return $this->purchaseAndConnect($workspaceId, self::PURCHASE_PREFIX.$workspaceId.'-', $e164, $country, $label, $another, false);
    }

    /**
     * The platform admin buys a brand-new number for every workspace.
     *
     * @param  bool  $another  confirmed after the carrier reported a purchase minutes earlier
     */
    public function buyShared(string $e164, string $country, ?string $label = null, bool $another = false): VoicePhoneNumber
    {
        $this->requireConfigured();
        $this->assertSharedCanAdd($e164);

        return $this->purchaseAndConnect(null, self::SHARED_PREFIX, $e164, $country, $label, $another, true);
    }

    /**
     * Takes a number off a workspace. One the workspace got through the app is released for
     * good, so it stops being billed. Any other is only disconnected, and can be picked again.
     *
     * @return bool whether it was released
     */
    public function remove(VoicePhoneNumber $number): bool
    {
        $this->requireConfigured();
        $this->assertNotInUse($number);

        // A setup that never finished must not undo the same number working for someone else.
        $workingElsewhere = VoicePhoneNumber::query()->where('e164', $number->e164)->whereKeyNot($number->id)
            ->whereIn('status', ['active', 'connecting'])->exists();
        $released = false;

        if (! $workingElsewhere) {
            $carrierId = (string) $number->zernio_number_id;
            // Find out whose it is before changing anything.
            $theirs = $carrierId !== '' && $this->boughtThroughApp($number, (string) $this->zernio->intentOf($carrierId));

            try {
                $this->provider->deleteNumber($number->e164);
                if ($carrierId !== '') {
                    $this->zernio->detachNumberFromTrunk($carrierId);
                }
                if (filled($number->zernio_trunk_id)) {
                    $this->zernio->deleteTrunk((string) $number->zernio_trunk_id);
                }
                if ($theirs) {
                    $this->zernio->releaseNumber($carrierId);
                    $released = true;
                }
            } catch (Throwable $e) {
                // Part of it may be undone, so it cannot be called ready. Removing again finishes the job.
                $number->forceFill(['status' => 'error', 'forward_to' => null, 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
                throw $e;
            }

            // An identity check that led to this number must not connect it again.
            if ($carrierId !== '') {
                VoiceNumberOrder::query()->where('workspace_id', $number->workspace_id)->where('zernio_number_id', $carrierId)
                    ->update(['status' => VoiceNumberOrder::READY]);
            }
        }

        $number->delete();

        return $released;
    }

    /** Someone calling the number back rings $to instead. Null stops that, and nobody answers. */
    public function forward(VoicePhoneNumber $number, ?string $to): void
    {
        $this->requireConfigured();

        if ($to !== null) {
            if ($number->status !== 'active') {
                throw new NumberSetupException('This number is not ready yet.');
            }
            // Nobody answers our own numbers, and two could pass a call back and forth.
            if (VoicePhoneNumber::query()->where('e164', $to)->exists()) {
                throw new NumberSetupException('Enter a phone you can answer, not one of your calling numbers.');
            }
            if ($this->zernio->quote($number->e164, $to)['blocked']) {
                throw new NumberSetupException('Calls to that country are not enabled yet. Contact support to turn them on.');
            }
        }

        $this->provider->forwardIncomingCalls($number->e164, $to);
        $number->forceFill(['forward_to' => $to])->save();
    }

    /** Shared by a customer's own purchase and the admin's shared purchase. */
    private function purchaseAndConnect(?int $workspaceId, string $intentPrefix, string $e164, string $country, ?string $label, bool $another, bool $shared): VoicePhoneNumber
    {
        // The carrier refuses to sell one exact number where it needs documents first.
        if (rescue(fn () => $this->zernio->needsDocuments($country), false)) {
            throw new NumberSetupException('Numbers in that country need an identity check first. Choose the country again and select "Start identity check".');
        }

        try {
            $bought = $this->zernio->purchase($e164, $country, $intentPrefix.sha1($e164), $another);
        } catch (ConnectionException $e) {
            // No reply does not mean no sale: carry on if the number is already ours.
            report($e);
            $match = rescue(fn () => collect($this->appNumbers($workspaceId))->firstWhere('e164', $e164));
            if (! $match) {
                throw new NumberSetupException('Getting your number is taking longer than usual. Wait a minute, refresh this page and look under "Pick a number" before getting another one.');
            }
            $bought = ['id' => $match['id'], 'e164' => $e164];
        }
        if (isset($bought['kyc_url'])) {
            throw new NumberSetupException('That number needs an identity check first. Please contact support to get one.');
        }

        return $this->connect($workspaceId, $bought['e164'], $bought['id'], $label, null, $shared);
    }

    private function assertNotInUse(VoicePhoneNumber $number): void
    {
        $campaign = VoiceCampaign::query()->where('phone_number_id', $number->id)
            ->whereIn('status', VoiceAgent::BLOCKING_CAMPAIGN_STATUSES)->first();
        if ($campaign) {
            throw new NumberSetupException("{$number->e164} is used by the campaign \"{$campaign->name}\". Stop that campaign first, then remove the number.");
        }

        if (VoiceCallSession::query()->where('from_number', $number->e164)
            ->whereIn('status', VoiceCallSession::ACTIVE_STATUSES)->exists()) {
            throw new NumberSetupException('A call from this number is still going. Try again when it ends.');
        }
    }

    /** Whether the number was got through the app, which makes it ours to give up. */
    private function boughtThroughApp(VoicePhoneNumber $number, string $intent): bool
    {
        if ($number->shared) {
            return str_starts_with($intent, self::SHARED_PREFIX);
        }

        return str_starts_with($intent, self::PURCHASE_PREFIX.$number->workspace_id.'-')
            || str_starts_with($intent, VoiceNumberOrderService::INTENT_PREFIX.$number->workspace_id.'-');
    }

    /**
     * Carrier numbers that belong to this app, leaving out any registered with
     * another workspace's identity documents. Null lists the admin's view: none registered by a workspace.
     *
     * @return list<array{id: string, e164: string, country: string, intent: string}>
     */
    private function appNumbers(?int $workspaceId): array
    {
        $numbers = $this->zernio->listNumbers(
            array_values(VoicePhoneNumber::query()->whereNotNull('zernio_number_id')->pluck('zernio_number_id')->map(fn ($id) => (string) $id)->all()),
        );
        $prefix = VoiceNumberOrderService::INTENT_PREFIX;

        return array_values(array_filter(
            $numbers,
            fn (array $n) => ! str_starts_with($n['intent'], $prefix)
                || ($workspaceId !== null && str_starts_with($n['intent'], $prefix.$workspaceId.'-')),
        ));
    }

    /**
     * Refuses a number another workspace holds, one past the plan limit, or one the credits cannot cover.
     *
     * @param  string|null  $e164  null when the number is not known yet
     */
    public function assertCanAdd(int $workspaceId, ?string $e164 = null): void
    {
        if ($e164 !== null && VoicePhoneNumber::query()->where('e164', $e164)
            ->where(fn ($q) => $q->where('workspace_id', '!=', $workspaceId)->orWhereNull('workspace_id'))->exists()) {
            throw new NumberSetupException('That number is already in use.');
        }

        // Numbers still in an identity check have a place reserved.
        $mine = VoicePhoneNumber::query()->ownedBy($workspaceId)->where('status', 'active')->where('e164', '!=', (string) $e164)->count()
            + VoiceNumberOrder::query()->where('workspace_id', $workspaceId)->open()->count();
        $limits = app(AiCallingSettings::class)->forWorkspace($workspaceId);
        if ($mine >= $limits['max_numbers']) {
            throw new NumberSetupException('You have reached the number limit for your plan.');
        }

        $fee = (float) config('ai_calling.numbers.monthly_fee_credits');
        $credits = app(VoiceCredits::class);
        if ($fee > 0 && ! $limits['unlimited'] && $credits->balance($workspaceId) < $fee) {
            throw new NumberSetupException('A number costs '.rtrim(rtrim(number_format($fee, 2), '0'), '.').' credits a month. Add credits first, then get your number.');
        }
    }

    /**
     * Try a shared number again after its setup failed. The number is already in the carrier account,
     * so this only repeats the connection, and the row is updated rather than duplicated.
     */
    public function retryShared(VoicePhoneNumber $number): VoicePhoneNumber
    {
        $this->requireConfigured();
        if (! $number->shared || $number->status !== 'error') {
            throw new NumberSetupException('This number is already set up.');
        }
        if (blank($number->zernio_number_id)) {
            throw new NumberSetupException('Pick the number again from the list.');
        }

        return $this->connect(null, $number->e164, (string) $number->zernio_number_id, $number->label, null, true);
    }

    /** The carrier's reason in plain words when it is one we know, otherwise null. */
    private function carrierErrorMessage(Throwable $e): ?string
    {
        if (str_contains($e->getMessage(), 'WhatsApp verification') || str_contains($e->getMessage(), 'invalid_resource_state')) {
            return 'This number is still being verified by another service, such as WhatsApp. Wait a few minutes, then press Try again.';
        }

        return null;
    }

    /** A shared number is for everyone, so one number can only be set up once. */
    private function assertSharedCanAdd(string $e164): void
    {
        if (VoicePhoneNumber::query()->where('e164', $e164)->exists()) {
            throw new NumberSetupException('That number is already in use.');
        }
    }

    /** Customers cannot buy or add numbers while the platform provides them. */
    private function assertCustomersCanAddNumbers(): void
    {
        if (config('ai_calling.numbers.shared_mode')) {
            throw new NumberSetupException('Shared numbers are on, so Tourverse provides the calling numbers. You do not need to get one.');
        }
    }

    private function requireConfigured(): void
    {
        if (! $this->zernio->configured() || ! $this->provider->configured()) {
            throw new RuntimeException('Voice providers are not configured.');
        }
    }

    /** $workspaceId is null for a shared number. */
    public function connect(?int $workspaceId, string $e164, string $zernioNumberId, ?string $label = null, ?string $outboundAgentId = null, bool $shared = false): VoicePhoneNumber
    {
        if (! $this->zernio->configured() || ! $this->provider->configured()) {
            throw new RuntimeException('Zernio and Retell API keys must both be configured.');
        }

        $number = VoicePhoneNumber::query()->updateOrCreate(
            ['workspace_id' => $workspaceId, 'e164' => $e164, 'shared' => $shared],
            // Importing starts the number afresh, so any forwarding it had is gone.
            ['label' => $label, 'zernio_number_id' => $zernioNumberId, 'status' => 'connecting', 'last_error' => null, 'forward_to' => null],
        );

        $attached = false;
        try {
            $this->zernio->disableCalling($zernioNumberId);
            $trunk = $this->zernio->createRetellTrunk('Tourverse '.$e164);
            $this->zernio->attachNumberToTrunk($zernioNumberId, $trunk['id']);
            $attached = true;
            $this->provider->importNumber($e164, $trunk['termination_uri'], $trunk['username'], $trunk['password'], $outboundAgentId);

            $number->forceFill(['zernio_trunk_id' => $trunk['id'], 'status' => 'active'])->save();
            app(VoiceCredits::class)->chargeNumberFee($number);
        } catch (Throwable $e) {
            // Free the number again so setting it up can simply be retried.
            if ($attached) {
                rescue(fn () => $this->zernio->detachNumberFromTrunk($zernioNumberId));
            }
            $friendly = $this->carrierErrorMessage($e);
            $number->forceFill(['status' => 'error', 'last_error' => $friendly ?? mb_substr($e->getMessage(), 0, 500)])->save();

            if ($friendly !== null) {
                throw new NumberSetupException($friendly, previous: $e);
            }

            throw $e;
        }

        return $number->refresh();
    }
}
