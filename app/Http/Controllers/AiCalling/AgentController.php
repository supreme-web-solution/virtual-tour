<?php

namespace App\Http\Controllers\AiCalling;

use App\Models\VoiceAgent;
use App\Models\Workspace;
use App\Services\Voice\VoiceAgentService;
use App\Services\Voice\VoiceAgentTemplates;
use App\Services\Voice\VoiceCallContext;
use App\Services\Voice\VoiceProviderInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AgentController extends AiCallingController
{
    public function index(Workspace $currentWorkspace, VoiceProviderInterface $provider, VoiceCallContext $context): Response|RedirectResponse
    {
        $agents = $this->agentQuery($currentWorkspace)
            ->with(['latestVersion', 'campaigns' => fn ($q) => $q->whereIn('status', VoiceAgent::BLOCKING_CAMPAIGN_STATUSES)->select(['id', 'agent_id', 'name'])])
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE['agents']);
        // Deleting the only agent on the last page must not leave an empty page behind.
        if ($agents->isEmpty() && $agents->currentPage() > 1) {
            return redirect($agents->url($agents->lastPage()));
        }

        $voices = ['choices' => [], 'default_sample' => null];
        if ($provider->configured()) {
            try {
                $voices = cache()->remember('ai_calling.voices', 3600, function () use ($provider) {
                    $all = collect($provider->listVoices());

                    return [
                        // The provider list repeats names across engines; show each voice once.
                        'choices' => $all->unique(fn (array $v) => mb_strtolower($v['name'].'|'.$v['gender'].'|'.$v['accent']))
                            ->take(60)->values()->all(),
                        'default_sample' => data_get($all->firstWhere('id', config('ai_calling.retell.default_voice_id')), 'preview'),
                    ];
                });
            } catch (Throwable) {
                // The page still works: agents get the default voice.
            }
        }

        return Inertia::render('ai-calling/Agents', [
            // Live agents keep using their published version until they are published again.
            'agents' => $agents->through(fn (VoiceAgent $a) => $a->makeHidden('latestVersion')->toArray() + ['unpublished_changes' => $a->hasUnpublishedChanges()]),
            // Every live agent by name, for choosing one in the test call window.
            'published' => $this->agentQuery($currentWorkspace)->where('status', 'published')->latest()->get(['id', 'name', 'template']),
            'templates' => VoiceAgentTemplates::all(),
            'voices' => $voices['choices'],
            'default_voice_sample' => $voices['default_sample'],
            'numbers' => $this->activeNumbers($currentWorkspace),
            // Filled in from what the workspace already set up, so a new agent starts almost ready.
            'prefill' => [
                'business_name' => $currentWorkspace->name,
                'pricing' => $context->packagePricing($currentWorkspace),
            ],
        ]);
    }

    public function store(Request $request, Workspace $currentWorkspace): RedirectResponse
    {
        $data = $this->validated($request);
        $template = VoiceAgentTemplates::get($data['template']);

        $agent = VoiceAgent::query()->create(array_merge($data, [
            'user_id' => $request->user()->id,
            'workspace_id' => $currentWorkspace->id,
            'objective' => ($data['objective'] ?? null) ?: $template['objective'],
            'opening_line' => ($data['opening_line'] ?? null) ?: $template['opening_line'],
            'qualification_questions' => $data['qualification_questions'] ?: $template['questions'],
            'status' => 'draft',
        ]));

        $this->audit($currentWorkspace, 'agent_created', "Created agent {$agent->name}", 'voice_agent', $agent->id, ['template' => $agent->template]);
        $this->toast('Agent created. Publish it to start calling.');

        // The newest agent is on the first page.
        return to_route('ai-calling.agents.index', []);
    }

    public function update(Request $request, Workspace $currentWorkspace, int $agent): RedirectResponse
    {
        $record = $this->agentQuery($currentWorkspace)->findOrFail($agent);
        $data = $this->validated($request);
        $template = VoiceAgentTemplates::get($data['template']);

        // Clearing the goal or opening line means "use the standard one", as when creating.
        $record->fill(array_merge($data, [
            'objective' => ($data['objective'] ?? null) ?: $template['objective'],
            'opening_line' => ($data['opening_line'] ?? null) ?: $template['opening_line'],
        ]))->save();

        $this->audit($currentWorkspace, 'agent_updated', "Edited agent {$record->name} (not live until published)", 'voice_agent', $record->id);
        // Edits do not affect live calls until published again (a new version).
        $this->toast('Agent saved. Publish to apply changes to new calls.');

        return back();
    }

    /** Removes the agent from the app. Its past calls and finished campaigns stay in the history. */
    public function destroy(Workspace $currentWorkspace, int $agent): RedirectResponse
    {
        $record = $this->agentQuery($currentWorkspace)->findOrFail($agent);

        $campaign = $record->campaigns()->whereIn('status', VoiceAgent::BLOCKING_CAMPAIGN_STATUSES)->first();
        if ($campaign) {
            $this->toast("{$record->name} is used by the campaign \"{$campaign->name}\". Stop that campaign first, then delete the agent.", 'error');

            return back();
        }

        $record->forceFill(['status' => VoiceAgent::STATUS_DELETED])->save();
        $this->audit($currentWorkspace, 'agent_deleted', "Deleted agent {$record->name}", 'voice_agent', $record->id, [], 'warning');
        $this->toast('Agent deleted.');

        return back();
    }

    public function publish(Workspace $currentWorkspace, int $agent, VoiceAgentService $service): RedirectResponse
    {
        $record = $this->agentQuery($currentWorkspace)->findOrFail($agent);

        try {
            $record = $service->publish($record);
        } catch (Throwable $e) {
            report($e);
            $this->audit($currentWorkspace, 'agent_publish_failed', "Publishing {$record->name} failed", 'voice_agent', $record->id, ['error' => mb_substr($e->getMessage(), 0, 300)], 'error');
            $this->toast('We could not publish this agent right now. Please try again in a moment. If it keeps happening, contact support.', 'error');

            return back();
        }

        $this->audit($currentWorkspace, 'agent_published', "Published {$record->name} as version {$record->version}", 'voice_agent', $record->id, ['version' => $record->version]);
        $this->toast("Agent published (version {$record->version}).");

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'business_name' => ['required', 'string', 'max:150'],
            'template' => ['required', Rule::in(array_keys(VoiceAgentTemplates::all()))],
            'objective' => ['nullable', 'string', 'max:1500'],
            'voice_id' => ['nullable', 'string', 'max:100'],
            'language' => ['nullable', 'string', 'max:20'],
            'personality' => ['required', Rule::in(['professional', 'friendly', 'consultative', 'energetic'])],
            'speaking_speed' => ['required', Rule::in(['slow', 'normal', 'fast'])],
            'opening_line' => ['nullable', 'string', 'max:500'],
            'knowledge' => ['nullable', 'array'],
            'knowledge.*' => ['nullable', 'string', 'max:4000'],
            'qualification_questions' => ['nullable', 'array', 'max:10'],
            'qualification_questions.*' => ['nullable', 'string', 'max:300'],
            'restrictions' => ['nullable', 'string', 'max:1500'],
            'transfer_number' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'send_preview_email' => ['sometimes', 'boolean'],
        ], [
            'transfer_number.regex' => 'Start with + and the country code, digits only.',
        ]);

        $data['qualification_questions'] = array_values(array_filter($data['qualification_questions'] ?? []));
        $data['language'] = $data['language'] ?? 'en-US';
        if (filled($data['opening_line'] ?? null)) {
            $data['opening_line'] = VoiceAgentTemplates::withIntroduction($data['opening_line'], $data['business_name']);
        }

        return $data;
    }
}
