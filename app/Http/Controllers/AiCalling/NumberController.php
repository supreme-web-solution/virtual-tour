<?php

namespace App\Http\Controllers\AiCalling;

use App\Models\VoiceNumberOrder;
use App\Models\VoicePhoneNumber;
use App\Models\Workspace;
use App\Services\Voice\NumberSetupException;
use App\Services\Voice\RecentPurchaseException;
use App\Services\Voice\VoiceNumberOrderService;
use App\Services\Voice\VoiceNumberService;
use App\Services\Voice\ZernioVoiceClient;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Calling numbers: choosing or buying one, forwarding callbacks and removing it. */
class NumberController extends AiCallingController
{
    public function __construct(
        private readonly VoiceNumberService $numbers,
        private readonly VoiceNumberOrderService $orders,
        private readonly ZernioVoiceClient $zernio,
    ) {}

    /** Numbers this workspace can pick (JSON, loaded when the picker opens). */
    public function free(Workspace $currentWorkspace): JsonResponse
    {
        $canManage = $this->canManage($currentWorkspace);
        // While shared numbers are on, the platform provides them: nobody in a workspace buys one.
        $shared = (bool) config('ai_calling.numbers.shared_mode');
        $canBuy = (bool) config('ai_calling.numbers.allow_purchase') && $canManage && ! $shared;

        // An approved number is connected as soon as someone looks, not only on the schedule.
        $arrived = cache()->add("ai_calling.number_orders.{$currentWorkspace->id}", true, 30)
            ? rescue(fn () => $this->orders->sync($currentWorkspace->id), 0)
            : 0;

        $options = [
            'can_buy' => $canBuy,
            'shared' => $shared,
            'monthly_fee' => (float) config('ai_calling.numbers.monthly_fee_credits'),
            'rules' => $canBuy ? (object) rescue(fn () => $this->zernio->numberRules(), []) : (object) [],
            // The verification page holds personal documents, so only managers get its link.
            'orders' => $canManage ? $this->orderList($currentWorkspace) : [],
            'arrived' => $arrived,
            'support_email' => config('ai_calling.billing.support_email'),
        ];

        try {
            return response()->json(['numbers' => $this->numbers->freeNumbers($currentWorkspace->id)] + $options);
        } catch (Throwable $e) {
            $this->lookupFailed($currentWorkspace, $e);

            return response()->json(['numbers' => [], 'message' => 'We could not load numbers right now. Please try again.'] + $options);
        }
    }

    public function search(Request $request, Workspace $currentWorkspace): JsonResponse
    {
        $data = $request->validate(['country' => ['required', 'alpha', 'size:2'], 'area_code' => ['nullable', 'string', 'max:20']]);

        try {
            return response()->json(['numbers' => $this->numbers->search($data['country'], $data['area_code'] ?? null)]);
        } catch (Throwable $e) {
            $this->lookupFailed($currentWorkspace, $e);

            return response()->json(['numbers' => [], 'message' => 'We could not search for numbers right now. Please try again.']);
        }
    }

    /** Pick a number that is already available. */
    public function store(Request $request, Workspace $currentWorkspace): RedirectResponse
    {
        abort_unless($this->canManage($currentWorkspace), 403);
        $data = $request->validate(['e164' => ['required', 'regex:/^\+[1-9]\d{6,14}$/'], 'label' => ['nullable', 'string', 'max:120']]);

        return $this->setUp($currentWorkspace, $data['e164'], fn () => $this->numbers->connectFree($currentWorkspace->id, $data['e164'], $data['label'] ?? null), 'Number ready for calls.');
    }

    /** Get a brand-new number. */
    public function buy(Request $request, Workspace $currentWorkspace): RedirectResponse
    {
        abort_unless($this->canManage($currentWorkspace), 403);
        $data = $request->validate(['e164' => ['required', 'regex:/^\+[1-9]\d{6,14}$/'], 'country' => ['required', 'alpha', 'size:2'], 'label' => ['nullable', 'string', 'max:120'], 'another' => ['boolean']]);

        return $this->setUp($currentWorkspace, $data['e164'], fn () => $this->numbers->buyAndConnect($currentWorkspace->id, $data['e164'], $data['country'], $data['label'] ?? null, $request->boolean('another')), 'Your new number is ready for calls.');
    }

    /** Send the customer to the identity check for a number in a country that requires one. */
    public function verify(Request $request, Workspace $currentWorkspace): Response
    {
        abort_unless($this->canManage($currentWorkspace), 403);
        if (config('ai_calling.numbers.shared_mode')) {
            $this->toast('Shared numbers are on, so Tourverse provides the calling numbers. You do not need to get one.', 'error');

            return back();
        }
        $data = $request->validate(['country' => ['required', 'alpha', 'size:2'], 'number_type' => ['required', 'in:local,national,mobile']]);

        try {
            $order = $this->orders->start(
                $currentWorkspace->id,
                $request->user()?->id,
                $data['country'],
                $data['number_type'],
                route('ai-calling.index', []),
            );
        } catch (NumberSetupException $e) {
            $this->toast($e->getMessage(), 'error');

            return back();
        } catch (Throwable $e) {
            report($e);
            $this->audit($currentWorkspace, 'number_check_failed', 'Could not start an identity check', 'phone_number', null, ['error' => mb_substr($e->getMessage(), 0, 300)], 'error');
            $this->toast('We could not start the identity check right now. Please try again, or contact support.', 'error');

            return back();
        }

        $this->audit($currentWorkspace, 'number_check_started', "Identity check opened for a {$order->country} number", 'voice_number_order', $order->id);

        return Inertia::location($order->verification_url);
    }

    public function cancelOrder(Workspace $currentWorkspace, int $order): RedirectResponse
    {
        abort_unless($this->canManage($currentWorkspace), 403);
        $record = VoiceNumberOrder::query()->where('workspace_id', $currentWorkspace->id)->findOrFail($order);

        try {
            $this->orders->cancel($record);
        } catch (NumberSetupException $e) {
            $this->toast($e->getMessage(), 'error');

            return back();
        }

        $this->toast('Removed.');

        return back();
    }

    /** Choose the phone that rings when someone calls a number back, or stop forwarding. */
    public function forward(Request $request, Workspace $currentWorkspace, int $number): RedirectResponse
    {
        abort_unless($this->canManage($currentWorkspace), 403);
        $record = VoicePhoneNumber::query()->where('workspace_id', $currentWorkspace->id)->findOrFail($number);
        // Numbers are often typed with spaces, brackets or dashes.
        $request->merge(['forward_to' => preg_replace('/[\s().-]+/', '', $request->string('forward_to')->toString()) ?: null]);
        $to = $request->validate(
            ['forward_to' => ['nullable', 'regex:/^\+[1-9]\d{6,14}$/']],
            ['forward_to.regex' => 'Enter the full number, starting with + and the country code.'],
        )['forward_to'] ?? null;

        try {
            $this->numbers->forward($record, $to);
        } catch (NumberSetupException $e) {
            return back()->withErrors(['forward_to' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);
            $this->audit($currentWorkspace, 'number_forwarding_failed', "Changing where calls to {$record->e164} go failed", 'phone_number', $record->id, ['error' => mb_substr($e->getMessage(), 0, 300)], 'error');

            return back()->withErrors(['forward_to' => 'We could not save that right now. Please try again, or contact support.']);
        }

        $this->audit(
            $currentWorkspace,
            $to ? 'number_forwarding_set' : 'number_forwarding_off',
            $to ? "Calls back to {$record->e164} now ring {$to}" : "Stopped forwarding calls back to {$record->e164}",
            'phone_number',
            $record->id,
        );
        $this->toast($to ? "Calls back to this number now ring {$to}." : 'Forwarding is off.');

        return back();
    }

    public function destroy(Workspace $currentWorkspace, int $number): RedirectResponse
    {
        abort_unless($this->canManage($currentWorkspace), 403);
        $record = VoicePhoneNumber::query()->where('workspace_id', $currentWorkspace->id)->findOrFail($number);

        try {
            $released = $this->numbers->remove($record);
        } catch (NumberSetupException $e) {
            // Shown in the window that asked, which may be far down the page.
            return back()->withErrors(['remove_number' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);
            $this->audit($currentWorkspace, 'number_remove_failed', "Removing {$record->e164} failed", 'phone_number', $record->id, ['error' => mb_substr($e->getMessage(), 0, 300)], 'error');

            return back()->withErrors(['remove_number' => 'We could not remove that number right now. Please try again, or contact support.']);
        }

        $this->audit($currentWorkspace, 'number_removed', "Removed the number {$record->e164}", 'phone_number', $record->id, ['released' => $released], 'warning');
        $this->toast('Number removed.');

        return back();
    }

    /** @return list<array<string, mixed>> */
    private function orderList(Workspace $workspace): array
    {
        return array_values(VoiceNumberOrder::query()
            ->where('workspace_id', $workspace->id)
            ->whereNotIn('status', [VoiceNumberOrder::READY, VoiceNumberOrder::CANCELLED])
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (VoiceNumberOrder $order) => [
                'id' => $order->id,
                'country' => $order->country,
                'number_type' => $order->number_type,
                'status' => $order->status,
                'e164' => $order->e164,
                'note' => $order->note,
                'continue_url' => $order->status === VoiceNumberOrder::AWAITING_DOCUMENTS && $order->expires_at?->isFuture() ? $order->verification_url : null,
                'id_check_url' => in_array($order->status, [VoiceNumberOrder::IN_REVIEW, VoiceNumberOrder::ACTION_NEEDED], true) ? $order->id_check_url : null,
            ])
            ->all());
    }

    private function setUp(Workspace $workspace, string $e164, Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (RecentPurchaseException $e) {
            // The picker asks "get this one too?" and sends it again.
            return back()->withErrors(['another_number' => $e->getMessage()]);
        } catch (NumberSetupException $e) {
            $this->audit($workspace, 'number_connect_failed', "Setting up {$e164} failed", 'phone_number', null, ['error' => $e->getMessage()], 'warning');
            $this->toast($e->getMessage(), 'error');

            return back();
        } catch (Throwable $e) {
            report($e);
            $this->audit($workspace, 'number_connect_failed', "Setting up {$e164} failed", 'phone_number', null, ['error' => mb_substr($e->getMessage(), 0, 300)], 'error');
            $this->toast('We could not set up that number right now. Please try again, or contact support.', 'error');

            return back();
        }

        $this->audit($workspace, 'number_connected', "Number {$e164} is ready", 'phone_number');
        $this->toast($success);

        return back();
    }

    /** One error entry per 10 minutes, so a broken carrier account shows in the Activity log without flooding it. */
    private function lookupFailed(Workspace $workspace, Throwable $e): void
    {
        report($e);
        if (cache()->add('ai_calling.lookup_failed.'.$workspace->id, 1, now()->addMinutes(10))) {
            $this->audit($workspace, 'number_lookup_failed', 'Could not load phone numbers', null, null, ['error' => mb_substr($e->getMessage(), 0, 300)], 'error');
        }
    }
}
