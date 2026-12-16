<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VoiceAuditLog;
use App\Models\VoicePhoneNumber;
use App\Models\VoiceSetting;
use App\Models\Workspace;
use App\Services\Voice\AiCallingSettings;
use App\Services\Voice\PublicUrl;
use App\Services\Voice\VoiceAudit;
use App\Services\Voice\VoiceCredits;
use App\Services\Voice\VoiceProviderInterface;
use App\Services\Voice\ZernioVoiceClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/** Platform admins manage who has AI Calling, plus plan, number, pricing and capacity settings. */
class AdminAiCallingSettingsController extends Controller
{
    public function index(Request $request, AiCallingSettings $settings, VoiceCredits $credits, VoiceProviderInterface $provider, ZernioVoiceClient $zernio): Response
    {
        $search = trim((string) $request->query('q', ''));
        // A typed search looks through every account, on or off, so the filter only applies to browsing.
        $only = $search === '' && $request->query('only') === 'off' ? 'off' : 'all';

        $workspaces = $this->matchingWorkspaces($search, $only)
            ->with('owner:id,name,email')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(function (Workspace $workspace) use ($credits): array {
                $row = VoiceSetting::query()->where('workspace_id', $workspace->id)->first(['unlimited', 'max_numbers']);

                return [
                    'id' => $workspace->id,
                    'ulid' => $workspace->ulid,
                    'name' => $workspace->name,
                    'owner' => $workspace->owner->name,
                    'email' => $workspace->owner->email,
                    'enabled' => ! $workspace->ai_calling_disabled,
                    'balance' => round($credits->balance($workspace->id), 2),
                    'unlimited' => $row?->unlimited === null ? 'default' : ($row->unlimited ? 'on' : 'off'),
                    'max_numbers' => $row?->max_numbers,
                ];
            });

        return Inertia::render('admin/AiCallingSettings', [
            'numbersPanel' => Inertia::optional(fn (): array => app()->call([app(AdminAiCallingNumbersController::class), 'panel'])),
            'sharedActive' => VoicePhoneNumber::query()->shared()->where('status', 'active')->count(),
            'settings' => $settings->describe(),
            'workspaces' => $workspaces,
            'q' => $search,
            'only' => $only,
            'off_count' => Workspace::query()->where('ai_calling_disabled', true)->count(),
            'matching_total' => $this->matchingWorkspaces($search, $only)->count(),
            // Workspaces never see these, so this is where they are noticed.
            'failures' => VoiceAuditLog::query()
                ->failures()
                ->with('workspace:id,name')
                ->latest('id')
                ->paginate(10, ['*'], 'failures_page')
                ->withQueryString()
                ->through(fn (VoiceAuditLog $log) => [
                    'id' => $log->id,
                    'at' => $log->created_at?->toIso8601String(),
                    'workspace' => $log->workspace?->name,
                    'summary' => $log->summary,
                    'error' => data_get($log->meta, 'error'),
                ]),
            'status' => [
                'voice' => $provider->configured(),
                'numbers' => $zernio->configured(),
                'public_address' => PublicUrl::reachable(),
            ],
        ]);
    }

    public function update(Request $request, AiCallingSettings $settings): RedirectResponse
    {
        $rules = [];
        foreach (AiCallingSettings::definitions() as $key => $definition) {
            $rules[$key] = ['sometimes', 'nullable', ...match ($definition['type']) {
                'bool' => ['boolean'],
                'int' => ['integer', 'min:0', 'max:100000'],
                'float' => ['numeric', 'min:0', 'max:1000000'],
                default => $key === 'support_email' ? ['email', 'max:191'] : ['url', 'max:500'],
            }];
        }
        $data = $request->validate($rules);

        $settings->save($data);

        Log::channel('ai_calling')->info('AI Calling settings changed', ['by' => $request->user()->id, 'keys' => array_keys($data)]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Settings saved.']);

        return back();
    }

    /** @return Builder<Workspace> */
    private function matchingWorkspaces(string $search, string $only): Builder
    {
        return Workspace::query()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhereHas('owner', fn (Builder $owner) => $owner->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->when($search === '' && $only === 'off', fn (Builder $q) => $q->where('ai_calling_disabled', true));
    }

    public function updateWorkspace(Request $request, Workspace $workspace): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'unlimited' => ['required', 'in:default,on,off'],
            'max_numbers' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        if (array_key_exists('enabled', $data)) {
            $workspace->forceFill(['ai_calling_disabled' => ! $data['enabled']])->save();
        }

        VoiceSetting::query()->updateOrCreate(['workspace_id' => $workspace->id], [
            'unlimited' => match ($data['unlimited']) {
                'on' => true,
                'off' => false,
                default => null,
            },
            'max_numbers' => $data['max_numbers'] ?? null,
        ]);

        app(VoiceAudit::class)->user($request->user(), $workspace->id, 'org_settings_changed', 'Workspace AI Calling plan changed by an admin', null, null, [
            'unlimited' => $data['unlimited'], 'max_numbers' => $data['max_numbers'] ?? null,
        ], 'warning');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Workspace updated.']);

        return back();
    }
}
