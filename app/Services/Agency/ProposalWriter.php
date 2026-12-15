<?php

namespace App\Services\Agency;

use App\Contracts\AI\StructuredOutputProvider;
use App\Enums\AgencyMarket;
use App\Enums\GenerationStatus;
use App\Enums\GenerationType;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\ProviderException;
use App\Models\AiGeneration;
use App\Models\Proposal;
use App\Models\User;
use App\Services\AI\GenerationLifecycle;
use App\Services\AI\StructuredRequest;
use App\Services\Credits\CreditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes a proposal's text sections with the text model. Prices and line
 * items stay as the agency set them. Credits are charged only on success.
 */
class ProposalWriter
{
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
     * @return array{overview: string, solution: string, scope: list<string>, deliverables: list<string>, timeline: string, payment_terms: string, terms: string}
     *
     * @throws ValidationException
     */
    public function write(Proposal $proposal, User $user, string $extra): array
    {
        if (! $this->isAvailable()) {
            throw ValidationException::withMessages(['ai' => __('AI writing is not set up yet.')]);
        }

        $generation = DB::transaction(function () use ($proposal, $user): AiGeneration {
            $generation = new AiGeneration([
                'user_id' => $user->id,
                'generation_type' => GenerationType::Proposal,
                'provider' => $this->ai->name(),
                'status' => GenerationStatus::Queued,
                'input_payload' => ['title' => $proposal->title, 'proposal_id' => $proposal->ulid],
            ]);
            $generation->workspace_id = $proposal->workspace_id;
            $generation->save();

            try {
                $this->credits->reserve($generation);
            } catch (InsufficientCreditsException $exception) {
                throw ValidationException::withMessages(['ai' => __('You need :count credits to write a proposal. Top up your credits to continue.', ['count' => $exception->required])]);
            }

            return $generation;
        });

        $this->lifecycle->advance($generation, GenerationStatus::Processing);
        $text = ['type' => 'string'];
        $list = ['type' => 'array', 'items' => ['type' => 'string']];

        try {
            $result = $this->ai->generate(new StructuredRequest(
                model: (string) config('ai.providers.openai.text_model'),
                instructions: $this->instructions(),
                prompt: $this->prompt($proposal, $user, $extra),
                schemaName: 'proposal',
                schema: [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => array_keys(Proposal::EMPTY_CONTENT),
                    'properties' => [
                        'overview' => $text,
                        'solution' => $text,
                        'scope' => $list,
                        'deliverables' => $list,
                        'timeline' => $text,
                        'payment_terms' => $text,
                        'terms' => $text,
                    ],
                ],
                maxOutputTokens: 3000,
            ));
        } catch (ProviderException $exception) {
            $this->lifecycle->fail($generation, $exception->getMessage());

            throw ValidationException::withMessages(['ai' => __('The proposal could not be written right now. Your credits were not used. Please try again.')]);
        }

        $content = $this->clean($result->data);

        if (trim($content['overview']) === '' && $content['scope'] === []) {
            $this->lifecycle->fail($generation, 'The AI returned an empty proposal.');

            throw ValidationException::withMessages(['ai' => __('The proposal came back empty. Your credits were not used. Please try again.')]);
        }

        $generation->refresh();
        $generation->model = $result->model;
        $generation->actual_cost = $result->costUsd;
        $generation->mergeOutput($content);
        $generation->save();
        $this->lifecycle->complete($generation);

        return $content;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{overview: string, solution: string, scope: list<string>, deliverables: list<string>, timeline: string, payment_terms: string, terms: string}
     */
    protected function clean(array $data): array
    {
        $text = fn (string $key, int $limit): string => trim(Str::limit(is_string($data[$key] ?? null) ? $data[$key] : '', $limit, ''));
        $list = fn (string $key): array => array_values(array_slice(array_filter(array_map(
            fn (mixed $line): string => is_string($line) ? trim(Str::limit($line, 300, '')) : '',
            is_array($data[$key] ?? null) ? $data[$key] : [],
        )), 0, 12));

        return [
            'overview' => $text('overview', 3000),
            'solution' => $text('solution', 3000),
            'scope' => $list('scope'),
            'deliverables' => $list('deliverables'),
            'timeline' => $text('timeline', 1000),
            'payment_terms' => $text('payment_terms', 1000),
            'terms' => $text('terms', 2000),
        ];
    }

    protected function instructions(): string
    {
        return <<<'TXT'
        You write client proposals for a small agency that creates 360° virtual tours for businesses.
        Write in a confident, warm, professional tone, in plain language, addressed to the business.
        Sections:
        - overview: 1–2 short paragraphs on the business's situation and what the tour will do for them.
        - solution: 1–2 short paragraphs describing the recommended virtual tour and why it fits.
        - scope: 3–8 short bullet points of the work the agency will do.
        - deliverables: 2–6 short bullet points of what the business receives.
        - timeline: one or two sentences.
        - payment_terms: one or two sentences. Keep the agency's existing payment terms if given.
        - terms: a short paragraph of plain-language terms. Keep the agency's existing terms if given.
        Rules:
        - Use only the facts given. Never invent statistics, results, past clients, awards, dates or prices, and do not repeat the price: it is shown separately.
        - No placeholders in square brackets. Plain text only, no markdown, no bullet symbols inside list items. Use blank lines between paragraphs.
        TXT;
    }

    protected function prompt(Proposal $proposal, User $user, string $extra): string
    {
        $workspace = $proposal->workspace;
        $profile = $workspace->agencyProfile();
        $for = $proposal->subject();
        $package = $proposal->package;
        $sections = $proposal->sections();

        $lines = [
            'Agency: '.$workspace->brandName().', proposal written by '.$user->name,
            $profile['tagline'] ? 'Agency tagline: '.$profile['tagline'] : null,
            ($profile['city'] || $profile['country']) ? 'Agency based in: '.implode(', ', array_filter([$profile['city'], $profile['country']])) : null,
            '',
            'Business: '.($for->name ?? $proposal->recipient_name ?? 'the client'),
            $proposal->recipient_name ? 'Contact person: '.$proposal->recipient_name : null,
            '',
            ...($for === null ? [] : [
                $for->category ? 'Industry: '.(AgencyMarket::tryFrom($for->category)?->label() ?? $for->category) : null,
                ($for->city || $for->country) ? 'Location: '.implode(', ', array_filter([$for->city, $for->country])) : null,
                $for->website ? 'Their website: '.$for->website : null,
                $for->notes ? 'Notes about them: '.Str::limit($for->notes, 600) : null,
            ]),
            '',
            'Line items: '.implode('; ', array_map(fn (array $item): string => $item['name'], $proposal->items ?? [])),
        ];

        if ($package !== null) {
            $lines[] = 'Package: '.$package->name.($package->description ? ' — '.$package->description : '');
            $lines[] = 'Package details: '.implode(', ', array_filter([
                $package->scenes ? "up to {$package->scenes} scenes" : null,
                $package->includes_hotspots ? 'interactive hotspots' : null,
                $package->includes_floor_plan ? 'a floor plan' : null,
                $package->includes_branding ? 'their own branding' : null,
                $package->hosting_months ? "{$package->hosting_months} ".Str::plural('month', $package->hosting_months).' of hosting' : null,
                $package->delivery_days ? "delivery within {$package->delivery_days} days" : null,
            ]));
        }

        $lines[] = $sections['payment_terms'] ? 'Existing payment terms: '.$sections['payment_terms'] : null;
        $lines[] = $sections['terms'] ? 'Existing terms: '.$sections['terms'] : null;

        if (trim($extra) !== '') {
            $lines[] = '';
            $lines[] = 'Extra instructions from the agency: '.Str::limit(trim($extra), 500, '');
        }

        return implode("\n", array_filter($lines, fn (?string $line): bool => $line !== null));
    }
}
