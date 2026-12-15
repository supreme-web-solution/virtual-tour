<?php

namespace App\Services\Voice;

use App\Models\Prospect;
use App\Models\ServicePackage;
use App\Models\VoiceAgent;
use App\Models\Workspace;

/**
 * What the agent is told about the business it is ringing. Read from the
 * prospect at dial time, so details added after the list was made still count.
 */
class VoiceCallContext
{
    /** @return array<string, string> */
    public function variables(VoiceAgent $agent, ?Prospect $prospect): array
    {
        return [
            'agent_name' => $agent->name,
            'business_name' => $agent->business_name,
            'contact_company' => $prospect !== null ? $prospect->name : 'your business',
            'business_category' => $prospect?->category ?: 'local business',
            'business_city' => $prospect?->city ?: 'your area',
            'google_rating' => $this->rating($prospect),
            'tour_status' => $this->tourStatus($prospect),
            'email_on_file' => $prospect?->email ?: 'none',
        ];
    }

    /** The agency's own packages, offered as the starting point for what an agent may quote. */
    public function packagePricing(Workspace $workspace): string
    {
        return ServicePackage::query()->where('workspace_id', $workspace->id)
            ->where('is_active', true)->orderBy('price_cents')->limit(8)->get()
            ->map(function (ServicePackage $package): string {
                $price = number_format($package->price_cents / 100, $package->price_cents % 100 === 0 ? 0 : 2);

                return trim("{$package->name}: \${$price}".($package->description ? ". {$package->description}" : ''));
            })
            ->implode("\n");
    }

    private function rating(?Prospect $prospect): string
    {
        return $prospect?->rating
            ? number_format((float) $prospect->rating, 1).' stars from '.(int) $prospect->reviews_count.' Google reviews'
            : 'unknown';
    }

    private function tourStatus(?Prospect $prospect): string
    {
        if ($prospect === null) {
            return 'unknown';
        }

        return match ($prospect->tour_status->value ?? null) {
            'has_tour' => 'They already have a virtual tour, so talk about a fresher, higher quality one.',
            'no_tour' => 'They do not appear to have a virtual tour, so talk about helping customers see the place before they visit.',
            default => 'We do not know whether they have a virtual tour. Ask.',
        };
    }
}
