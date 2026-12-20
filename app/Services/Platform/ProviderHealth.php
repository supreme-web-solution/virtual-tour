<?php

namespace App\Services\Platform;

use App\Models\ProviderCheck;
use App\Models\ProviderEvent;
use App\Services\Billing\PlanCheckout;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Knows how each outside service the app depends on is doing: whether its key
 * works, how much credit is left where the service says, and which real calls
 * recently failed because the account was out of credit or the key was refused.
 * Nothing here ever holds or shows a key.
 */
class ProviderHealth
{
    /** Mindcase searches cost under a dollar, so below this a few searches will stop it. */
    public const MINDCASE_LOW_DOLLARS = 2.0;

    /** Share of the plan's monthly credits at which Cloudinary is flagged. */
    public const CLOUDINARY_WARN_PERCENT = 80.0;

    public function __construct(protected ConnectionTester $tester, protected PlatformSettings $settings) {}

    /**
     * Every provider, with what it powers, in the order they are shown.
     *
     * @return array<string, array{label: string, powers: string, required: bool, balance: bool}>
     */
    public function providers(): array
    {
        return [
            'openai' => ['label' => 'OpenAI', 'powers' => 'Descriptions, proposals, messages, photo reading and enhancing.', 'required' => true, 'balance' => false],
            'cloudinary' => ['label' => 'Cloudinary', 'powers' => 'Storage for every photo, panorama and video.', 'required' => true, 'balance' => true],
            'skybox' => ['label' => 'Skybox', 'powers' => '360° rooms made from a description or a photo.', 'required' => true, 'balance' => false],
            'fal' => ['label' => 'fal.ai', 'powers' => 'Videos, music and photo upscaling.', 'required' => true, 'balance' => false],
            'mindcase' => ['label' => 'Mindcase', 'powers' => 'Find businesses, Agent finder and Decision makers.', 'required' => true, 'balance' => true],
            'retell' => ['label' => 'Retell', 'powers' => 'The AI voice agent that phones prospects.', 'required' => false, 'balance' => false],
            'zernio' => ['label' => 'Zernio', 'powers' => 'The phone numbers AI calls go out from.', 'required' => false, 'balance' => false],
            'cloudflare' => ['label' => 'Cloudflare', 'powers' => 'Custom domains for agencies.', 'required' => false, 'balance' => false],
            'resend' => ['label' => 'Email (Resend)', 'powers' => 'Invoices, proposals, invitations and password resets.', 'required' => true, 'balance' => false],
            'plan_payments' => ['label' => 'Plan payments', 'powers' => 'Stripe and PayPal, where agencies pay for a plan.', 'required' => false, 'balance' => false],
        ];
    }

    /**
     * What the page shows: the last check of each provider plus any open problems.
     *
     * @return array<int, array<string, mixed>>
     */
    public function overview(): array
    {
        $checks = ProviderCheck::query()->get()->keyBy('provider');
        $open = ProviderEvent::query()->open()->latest('occurred_at')->get()->groupBy('provider');

        return collect($this->providers())->map(function (array $provider, string $key) use ($checks, $open): array {
            $check = $checks->get($key);
            $problems = $open->get($key, collect());
            $credit = $problems->firstWhere('kind', ProviderEvent::CREDIT);
            $refused = $problems->firstWhere('kind', ProviderEvent::KEY);

            [$state, $message] = match (true) {
                $check?->state === 'missing' => ['missing', $check->message],
                $credit !== null => ['problem', (string) __('Ran out of credit on :when. Top it up, then press "Topped up".', ['when' => $credit->occurred_at->format('M j, g:i a')])],
                $refused !== null => ['problem', (string) __('A real request was refused on :when. Check the key.', ['when' => $refused->occurred_at->format('M j, g:i a')])],
                $check === null => ['unchecked', (string) __('Not checked yet.')],
                default => [$check->state, $check->message],
            };

            return [
                'key' => $key,
                'label' => $provider['label'],
                'powers' => $provider['powers'],
                'required' => $provider['required'],
                'hasBalance' => $provider['balance'],
                'state' => $state,
                'message' => $message,
                'balance' => $check?->balance_label,
                'usagePercent' => $check?->usage_percent,
                'checkedAt' => $check?->checked_at?->toIso8601String(),
                'openProblems' => $problems->count(),
            ];
        })->values()->all();
    }

    /**
     * Tests one provider now and remembers the answer.
     */
    public function refresh(string $key): ProviderCheck
    {
        abort_unless(array_key_exists($key, $this->providers()), 404);

        [$state, $message, $balanceLabel, $usage] = $this->inspect($key);

        // A balance that is healthy again means an earlier "out of credit" is over.
        if ($state === 'ok') {
            $this->resolve($key);
        }

        return ProviderCheck::updateOrCreate(['provider' => $key], [
            'state' => $state,
            'message' => $message,
            'balance_label' => $balanceLabel,
            'usage_percent' => $usage,
            'checked_at' => now(),
        ]);
    }

    public function refreshAll(): void
    {
        foreach (array_keys($this->providers()) as $key) {
            $this->refresh($key);
        }
    }

    /**
     * Notes that a real call failed. Never throws: reporting a problem must not cause another.
     */
    public function report(string $provider, ?int $status, string $message, ?string $source = null): void
    {
        rescue(function () use ($provider, $status, $message, $source): void {
            $kind = $this->classify($status, $message);

            if ($kind === null || ! array_key_exists($provider, $this->providers())) {
                return;
            }

            $summary = mb_substr($message, 0, 480);
            $existing = ProviderEvent::query()->open()->where('provider', $provider)->where('kind', $kind)->first();

            if ($existing !== null) {
                $existing->update(['occurrences' => $existing->occurrences + 1, 'occurred_at' => now(), 'message' => $summary, 'source' => $source ?? $existing->source]);

                return;
            }

            ProviderEvent::create(['provider' => $provider, 'kind' => $kind, 'message' => $summary, 'source' => $source, 'occurred_at' => now()]);
        }, report: false);
    }

    /**
     * The admin says the account has been topped up.
     */
    public function resolve(string $provider): void
    {
        ProviderEvent::query()->open()->where('provider', $provider)->update(['resolved_at' => now()]);
    }

    /**
     * @return 'credit'|'key'|'limit'|null
     */
    public function classify(?int $status, string $message): ?string
    {
        $text = strtolower($message);

        return match (true) {
            $status === 402, str_contains($text, 'rejected_balance'), str_contains($text, 'insufficient'), str_contains($text, 'exceeded your current quota'), str_contains($text, 'out of credit'), str_contains($text, 'balance is too low'), str_contains($text, 'billing') => ProviderEvent::CREDIT,
            $status === 401, $status === 403 => ProviderEvent::KEY,
            $status === 429 => ProviderEvent::LIMIT,
            default => null,
        };
    }

    /**
     * @return array{0: string, 1: string|null, 2: string|null, 3: float|null}
     */
    protected function inspect(string $key): array
    {
        if ($this->isMissing($key)) {
            return ['missing', __('Not set up yet. Add its key under Settings.'), null, null];
        }

        $result = $this->tester->test($key);

        if (! $result['ok']) {
            return [$result['state'] === 'unreachable' ? 'unreachable' : 'problem', $result['message'], null, null];
        }

        return match ($key) {
            'mindcase' => $this->mindcase($result['message']),
            'cloudinary' => $this->cloudinary($result['message']),
            default => ['ok', $result['message'], null, null],
        };
    }

    protected function isMissing(string $key): bool
    {
        return match ($key) {
            'resend' => blank(config('services.resend.key')),
            'plan_payments' => app(PlanCheckout::class)->providers() === [],
            default => ! $this->settings->connected($key),
        };
    }

    /**
     * @return array{0: string, 1: string|null, 2: string|null, 3: float|null}
     */
    protected function mindcase(string $message): array
    {
        try {
            $remaining = Http::withToken((string) config('services.mindcase.key'))->acceptJson()->connectTimeout(5)->timeout(15)
                ->get(rtrim((string) config('services.mindcase.base_url'), '/').'/balance')->json('usd_remaining');
        } catch (ConnectionException) {
            return ['ok', $message, null, null];
        }

        if (! is_numeric($remaining)) {
            return ['ok', $message, null, null];
        }

        $label = __(':amount left', ['amount' => '$'.number_format((float) $remaining, 2)]);

        return (float) $remaining < self::MINDCASE_LOW_DOLLARS
            ? ['low', __('Only :amount left. Searches will start failing when it runs out.', ['amount' => '$'.number_format((float) $remaining, 2)]), $label, null]
            : ['ok', $message, $label, null];
    }

    /**
     * @return array{0: string, 1: string|null, 2: string|null, 3: float|null}
     */
    protected function cloudinary(string $message): array
    {
        try {
            $usage = Http::withBasicAuth((string) config('services.cloudinary.api_key'), (string) config('services.cloudinary.api_secret'))
                ->acceptJson()->connectTimeout(5)->timeout(15)
                ->get('https://api.cloudinary.com/v1_1/'.rawurlencode((string) config('services.cloudinary.cloud_name')).'/usage')->json('credits');
        } catch (ConnectionException) {
            return ['ok', $message, null, null];
        }

        if (! is_array($usage) || ! isset($usage['usage'], $usage['limit'])) {
            return ['ok', $message, null, null];
        }

        $percent = (float) ($usage['used_percent'] ?? ($usage['limit'] > 0 ? $usage['usage'] / $usage['limit'] * 100 : 0));
        $label = __(':used of :limit monthly credits used', ['used' => round((float) $usage['usage'], 1), 'limit' => round((float) $usage['limit'], 1)]);

        return match (true) {
            $percent >= 100 => ['problem', __('Over this month\'s plan limit. Uploads and delivery may be blocked until it resets or the plan is upgraded.'), $label, $percent],
            $percent >= self::CLOUDINARY_WARN_PERCENT => ['low', __('Close to this month\'s plan limit.'), $label, $percent],
            default => ['ok', $message, $label, $percent],
        };
    }
}
