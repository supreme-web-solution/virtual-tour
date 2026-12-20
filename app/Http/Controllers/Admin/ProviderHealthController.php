<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProviderEvent;
use App\Services\Platform\ProviderHealth;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One place to see whether every outside service is working and has credit.
 * Only states and amounts are shown, never a key.
 */
class ProviderHealthController extends Controller
{
    public function index(ProviderHealth $health): Response
    {
        $labels = collect($health->providers())->map(fn (array $provider): string => $provider['label']);

        return Inertia::render('admin/ProviderHealth', [
            'providers' => $health->overview(),
            'events' => ProviderEvent::query()->latest('occurred_at')->limit(30)->get()->map(fn (ProviderEvent $event): array => [
                'id' => $event->id,
                'provider' => $labels->get($event->provider, $event->provider),
                'kind' => $event->kind,
                'message' => $event->message,
                'source' => $event->source,
                'occurrences' => $event->occurrences,
                'occurredAt' => $event->occurred_at->toIso8601String(),
                'resolved' => $event->resolved_at !== null,
            ])->all(),
            'lowDollars' => ProviderHealth::MINDCASE_LOW_DOLLARS,
        ]);
    }

    /**
     * Test one provider, or every provider when none is named.
     */
    public function check(ProviderHealth $health, ?string $provider = null): RedirectResponse
    {
        $provider === null ? $health->refreshAll() : $health->refresh($provider);

        return back();
    }

    public function resolve(ProviderHealth $health, string $provider): RedirectResponse
    {
        abort_unless(array_key_exists($provider, $health->providers()), 404);

        $health->resolve($provider);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Marked as topped up. It will show as a problem again if a request fails.')]);

        return back();
    }
}
