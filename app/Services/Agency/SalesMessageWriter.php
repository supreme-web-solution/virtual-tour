<?php

namespace App\Services\Agency;

use App\Contracts\AI\StructuredOutputProvider;
use App\Enums\AgencyMarket;
use App\Enums\GenerationStatus;
use App\Enums\GenerationType;
use App\Enums\OutreachKind;
use App\Enums\TourPresence;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\ProviderException;
use App\Models\AiGeneration;
use App\Models\Prospect;
use App\Models\ServicePackage;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AI\GenerationLifecycle;
use App\Services\AI\StructuredRequest;
use App\Services\Credits\CreditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Drafts sales messages for a prospect with the text model: cold and
 * follow-up emails, WhatsApp, Instagram and LinkedIn messages and call
 * scripts. Each draft costs credits, charged only when it succeeds.
 */
class SalesMessageWriter
{
    public const TONES = ['friendly', 'professional', 'direct'];

    public function __construct(
        protected StructuredOutputProvider $ai,
        protected CreditService $credits,
        protected GenerationLifecycle $lifecycle,
    ) {}

    public function isAvailable(): bool
    {
        return $this->ai->isConfigured();
    }

    /**
     * @return array{subject: string, body: string}
     *
     * @throws ValidationException
     */
    public function write(Workspace $workspace, User $user, Prospect $prospect, OutreachKind $kind, string $tone, ?ServicePackage $package, string $extra): array
    {
        if (! $this->isAvailable()) {
            throw ValidationException::withMessages(['kind' => __('AI writing is not set up yet.')]);
        }

        $generation = DB::transaction(function () use ($workspace, $user, $prospect, $kind): AiGeneration {
            $generation = new AiGeneration([
                'user_id' => $user->id,
                'generation_type' => GenerationType::SalesMessage,
                'provider' => $this->ai->name(),
                'status' => GenerationStatus::Queued,
                'input_payload' => ['title' => "{$kind->label()} for {$prospect->name}", 'prospect_id' => $prospect->ulid, 'kind' => $kind->value],
            ]);
            $generation->workspace_id = $workspace->id;
            $generation->save();

            try {
                $this->credits->reserve($generation);
            } catch (InsufficientCreditsException $exception) {
                throw ValidationException::withMessages(['kind' => __('You need :count credit to write a message. Top up your credits to continue.', ['count' => $exception->required])]);
            }

            return $generation;
        });

        $this->lifecycle->advance($generation, GenerationStatus::Processing);

        try {
            $result = $this->ai->generate(new StructuredRequest(
                model: (string) config('ai.providers.openai.text_model'),
                instructions: $this->instructions($kind, $tone),
                prompt: $this->prompt($workspace, $user, $prospect, $package, $extra),
                schemaName: 'sales_message',
                schema: [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['subject', 'body'],
                    'properties' => ['subject' => ['type' => 'string'], 'body' => ['type' => 'string']],
                ],
                maxOutputTokens: 1500,
            ));
        } catch (ProviderException $exception) {
            $this->lifecycle->fail($generation, $exception->getMessage());

            throw ValidationException::withMessages(['kind' => __('The message could not be written right now. Your credit was not used. Please try again.')]);
        }

        $body = trim(Str::limit((string) ($result->data['body'] ?? ''), 5000, ''));

        if ($body === '') {
            $this->lifecycle->fail($generation, 'The AI returned an empty message.');

            throw ValidationException::withMessages(['kind' => __('The message came back empty. Your credit was not used. Please try again.')]);
        }

        $message = [
            'subject' => $kind->isEmail() ? trim(Str::limit((string) ($result->data['subject'] ?? ''), 200, '')) : '',
            'body' => $body,
        ];

        $generation->refresh();
        $generation->model = $result->model;
        $generation->actual_cost = $result->costUsd;
        $generation->mergeOutput($message);
        $generation->save();
        $this->lifecycle->complete($generation);

        return $message;
    }

    protected function instructions(OutreachKind $kind, string $tone): string
    {
        return <<<TXT
        You write sales outreach for a small agency that creates 360° virtual tours for businesses.
        Write in a {$tone} tone, in plain language, as the agency person named in the details. Write in English unless the business is clearly in a non-English-speaking country, in which case English is still fine.
        Format: {$kind->guidance()}
        Rules:
        - Use only the facts given. Never invent statistics, results, past clients, awards or prices. If a price is given you may mention it; otherwise do not mention prices.
        - Make it specific to this business and its industry: say how a virtual tour helps them (for example more bookings, fewer wasted viewings, better listings on Google Maps).
        - If the business already has a virtual tour, pitch an upgrade or a refresh instead of a first tour.
        - No placeholders in square brackets. Sign off with the sender's name and agency.
        - Plain text only, no markdown. Use blank lines between paragraphs.
        - Return the email subject in "subject" (an empty string when the format has no subject) and the message in "body".
        TXT;
    }

    protected function prompt(Workspace $workspace, User $user, Prospect $prospect, ?ServicePackage $package, string $extra): string
    {
        $profile = $workspace->agencyProfile();
        $agencyName = $workspace->brand()['display_name'] ?: $workspace->name;
        $markets = implode(', ', array_filter(array_map(fn (string $market): ?string => AgencyMarket::tryFrom($market)?->label(), $profile['markets'])));
        $website = $workspace->channel_slug && $workspace->website?->isPublished() ? route('agency.site', $workspace->channel_slug) : null;

        $lines = [
            'Sender: '.$user->name.' at '.$agencyName,
            $profile['tagline'] ? 'Agency tagline: '.$profile['tagline'] : null,
            $markets ? 'Agency specialises in: '.$markets : null,
            ($profile['city'] || $profile['country']) ? 'Agency based in: '.implode(', ', array_filter([$profile['city'], $profile['country']])) : null,
            $website ? 'Agency website with sample tours: '.$website : null,
            '',
            'Business: '.$prospect->name,
            $prospect->category ? 'Industry: '.(AgencyMarket::tryFrom($prospect->category)?->label() ?? $prospect->category) : null,
            $prospect->contact_name ? 'Contact person: '.$prospect->contact_name : null,
            ($prospect->city || $prospect->country) ? 'Location: '.implode(', ', array_filter([$prospect->city, $prospect->country])) : null,
            $prospect->rating !== null ? 'Google rating: '.$prospect->rating.($prospect->reviews_count ? " from {$prospect->reviews_count} reviews" : '') : null,
            $prospect->website ? 'Their website: '.$prospect->website : null,
            'Virtual tour today: '.match ($prospect->tour_status) {
                TourPresence::HasTour => 'they already have one',
                TourPresence::NoTour => 'they do not have one',
                TourPresence::Unknown => 'unknown',
            },
        ];

        if ($package !== null) {
            $includes = array_filter([
                $package->scenes ? "{$package->scenes} scenes" : null,
                $package->includes_hotspots ? 'interactive hotspots' : null,
                $package->includes_floor_plan ? 'a floor plan' : null,
                $package->includes_branding ? 'their own branding' : null,
                $package->hosting_months ? "{$package->hosting_months} ".Str::plural('month', $package->hosting_months).' of hosting' : null,
                $package->delivery_days ? "delivery in {$package->delivery_days} days" : null,
            ]);
            $lines[] = '';
            $lines[] = 'Package to suggest: '.$package->name.' at '.number_format($package->price_cents / 100, 2).' '.$package->currency.' ('.$package->billing->label().')';
            $lines[] = $includes ? 'It includes: '.implode(', ', $includes) : null;
            $lines[] = $package->description ? 'Package description: '.$package->description : null;
        }

        if (trim($extra) !== '') {
            $lines[] = '';
            $lines[] = 'Extra instructions from the sender: '.Str::limit(trim($extra), 500, '');
        }

        return implode("\n", array_filter($lines, fn (?string $line): bool => $line !== null));
    }
}
