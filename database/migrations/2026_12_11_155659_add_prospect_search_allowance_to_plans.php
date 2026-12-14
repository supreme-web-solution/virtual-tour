<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Give existing plans a business search allowance. Without the key a plan
     * would allow unlimited searches, and each search costs a paid API call.
     * Known plans get their default; custom plans get a modest allowance the
     * admin can change.
     */
    public function up(): void
    {
        /** @var list<array{slug: string, entitlements: array<string, mixed>}> $plans */
        $plans = (array) config('plans.defaults', []);
        $defaults = collect($plans)
            ->mapWithKeys(fn (array $plan): array => [$plan['slug'] => $plan['entitlements']['prospect_searches_per_month'] ?? 20]);

        DB::table('plans')->orderBy('id')->each(function (object $plan) use ($defaults): void {
            $entitlements = json_decode((string) $plan->entitlements, true) ?: [];

            if (array_key_exists('prospect_searches_per_month', $entitlements)) {
                return;
            }

            $entitlements['prospect_searches_per_month'] = $defaults->get($plan->slug, 20);

            DB::table('plans')->where('id', $plan->id)->update(['entitlements' => json_encode($entitlements)]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('plans')->orderBy('id')->each(function (object $plan): void {
            $entitlements = json_decode((string) $plan->entitlements, true) ?: [];
            unset($entitlements['prospect_searches_per_month']);

            DB::table('plans')->where('id', $plan->id)->update(['entitlements' => json_encode($entitlements)]);
        });
    }
};
