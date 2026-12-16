<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VoiceCallSession;
use App\Models\VoicePhoneNumber;
use App\Services\Voice\AiCallingSettings;
use App\Services\Voice\NumberSetupException;
use App\Services\Voice\RecentPurchaseException;
use App\Services\Voice\VoiceNumberService;
use App\Services\Voice\VoiceProviderInterface;
use App\Services\Voice\ZernioVoiceClient;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Throwable;

/**
 * Platform admins set up the numbers every workspace calls from while shared numbers are on,
 * and how many calls each one may place a day.
 */
class AdminAiCallingNumbersController extends Controller
{
    /**
     * What the numbers window on the AI calling settings page shows.
     *
     * @return array<string, mixed>
     */
    public function panel(VoiceNumberService $numbers, ZernioVoiceClient $zernio, VoiceProviderInterface $provider): array
    {
        $ready = $zernio->configured() && $provider->configured();
        $free = [];
        $problem = null;

        if ($ready) {
            try {
                $free = $numbers->sharedFree();
            } catch (Throwable $e) {
                report($e);
                $problem = 'We could not reach the number provider just now. Refresh to try again.';
            }
        }

        $shared = VoicePhoneNumber::query()->shared()->latest('id')->get();
        $callsToday = VoiceCallSession::query()->countsAsCall()
            ->whereIn('from_number', $shared->pluck('e164'))
            ->where('created_at', '>=', now(config('app.timezone'))->startOfDay())
            ->selectRaw('from_number, count(*) as total')->groupBy('from_number')->pluck('total', 'from_number');

        return [
            'sharedMode' => (bool) config('ai_calling.numbers.shared_mode'),
            'ready' => $ready,
            'problem' => $problem,
            'numbers' => $shared->map(fn (VoicePhoneNumber $number) => [
                'id' => $number->id,
                'e164' => $number->e164,
                'label' => $number->label,
                'status' => $number->status,
                'daily_call_limit' => $number->daily_call_limit,
                'calls_today' => (int) ($callsToday[$number->e164] ?? 0),
                'last_error' => $number->last_error,
            ])->values(),
            'free' => $free,
            'activeCount' => $shared->where('status', 'active')->count(),
        ];
    }

    /** Turn shared numbers on or off for every workspace. */
    public function toggle(Request $request, AiCallingSettings $settings): RedirectResponse
    {
        $on = $request->boolean('on');

        if ($on && ! VoicePhoneNumber::query()->shared()->where('status', 'active')->exists()) {
            return $this->reply('error', 'Add at least one number first. With none, nobody could place a call.');
        }

        $settings->save(['shared_numbers' => $on]);
        Log::channel('ai_calling')->info('Shared calling numbers '.($on ? 'turned on' : 'turned off'), ['by' => $request->user()->id]);

        return $this->reply('success', $on
            ? 'Shared numbers are on. Every workspace now calls from these numbers.'
            : 'Shared numbers are off. Workspaces use their own numbers again.');
    }

    public function search(Request $request, VoiceNumberService $numbers): JsonResponse
    {
        $data = $request->validate(['country' => ['required', 'alpha', 'size:2'], 'area_code' => ['nullable', 'string', 'max:20']]);

        try {
            return response()->json(['numbers' => $numbers->search($data['country'], $data['area_code'] ?? null)]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['numbers' => [], 'message' => 'We could not search for numbers right now. Please try again.']);
        }
    }

    /** Add a number that is already in the carrier account. */
    public function connect(Request $request, VoiceNumberService $numbers): RedirectResponse
    {
        $data = $request->validate(['e164' => ['required', 'regex:/^\+[1-9]\d{6,14}$/'], 'label' => ['nullable', 'string', 'max:120']]);

        return $this->setUp(fn () => $numbers->connectShared($data['e164'], $data['label'] ?? null), 'Number added. Everyone can call from it once shared numbers are on.');
    }

    /** Buy a brand-new number for everyone. */
    public function buy(Request $request, VoiceNumberService $numbers): RedirectResponse
    {
        $data = $request->validate([
            'e164' => ['required', 'regex:/^\+[1-9]\d{6,14}$/'], 'country' => ['required', 'alpha', 'size:2'],
            'label' => ['nullable', 'string', 'max:120'], 'another' => ['boolean'],
        ]);

        return $this->setUp(
            fn () => $numbers->buyShared($data['e164'], strtoupper($data['country']), $data['label'] ?? null, (bool) ($data['another'] ?? false)),
            'Number bought and added. Everyone can call from it once shared numbers are on.',
        );
    }

    /** Try a shared number again after its setup failed. */
    public function retry(int $number, VoiceNumberService $numbers): RedirectResponse
    {
        $record = VoicePhoneNumber::query()->shared()->findOrFail($number);

        return $this->setUp(fn () => $numbers->retryShared($record), "{$record->e164} is set up and ready.");
    }

    /** How many calls one shared number may place a day. Empty or 0 = no limit. */
    public function dailyLimit(Request $request, int $number): RedirectResponse
    {
        $record = VoicePhoneNumber::query()->shared()->findOrFail($number);
        $data = $request->validate(['daily_call_limit' => ['nullable', 'integer', 'min:0', 'max:100000']]);

        $limit = (int) ($data['daily_call_limit'] ?? 0) ?: null;
        $record->forceFill(['daily_call_limit' => $limit])->save();

        return $this->reply('success', $limit
            ? "{$record->e164} can place {$limit} calls a day."
            : "{$record->e164} has no daily call limit.");
    }

    public function destroy(int $number, VoiceNumberService $numbers, AiCallingSettings $settings): RedirectResponse
    {
        $record = VoicePhoneNumber::query()->shared()->findOrFail($number);

        try {
            $released = $numbers->remove($record);
        } catch (NumberSetupException $e) {
            return $this->reply('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return $this->reply('error', 'We could not remove that number right now. Please try again.');
        }

        // Nothing left to call from: stop sharing rather than leave every workspace stuck.
        if (! VoicePhoneNumber::query()->shared()->where('status', 'active')->exists() && config('ai_calling.numbers.shared_mode')) {
            $settings->save(['shared_numbers' => false]);

            return $this->reply('success', 'Number removed. It was the last one, so shared numbers are now off and workspaces use their own numbers.');
        }

        return $this->reply('success', $released ? 'Number removed and released: it is no longer billed.' : 'Number removed.');
    }

    /** Shows the message as a toast on the page that asked, the way the rest of AI Calling does. */
    private function reply(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }

    private function setUp(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (RecentPurchaseException $e) {
            return back()->withErrors(['another_number' => $e->getMessage()]);
        } catch (NumberSetupException $e) {
            return $this->reply('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return $this->reply('error', 'We could not set that number up. Nothing was kept, so you can try again: '.mb_substr($e->getMessage(), 0, 200));
        }

        return $this->reply('success', $success);
    }
}
