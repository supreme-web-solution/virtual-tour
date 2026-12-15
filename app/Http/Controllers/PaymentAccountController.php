<?php

namespace App\Http\Controllers;

use App\Enums\PaymentProvider;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Models\PaymentAccount;
use App\Services\Payments\OnlinePayments;
use App\Services\Payments\PaymentException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Connecting an agency's own payment provider. Owners and admins only.
 */
class PaymentAccountController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __construct(protected OnlinePayments $payments) {}

    public function store(Request $request, PaymentProvider $provider): RedirectResponse
    {
        [, $workspace] = $this->workspaceContext($request, 'manage');

        $rules = [];

        foreach ($provider->fields() as $field) {
            $rules[$field['name']] = ['required', 'string', 'max:255'];
        }

        /** @var array<string, string> $credentials */
        $credentials = $request->validate($rules);

        try {
            $account = $this->payments->connect($workspace, $provider, $credentials);
        } catch (PaymentException $exception) {
            throw ValidationException::withMessages([$provider->fields()[0]['name'] => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $account->isTestMode()
            ? __(':provider connected in test mode: no real money will move.', ['provider' => $provider->label()])
            : __(':provider connected. Clients can now pay on your invoices.', ['provider' => $provider->label()])]);

        return back();
    }

    public function update(Request $request, PaymentProvider $provider): RedirectResponse
    {
        $account = $this->account($request, $provider);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $account->update(['enabled' => (bool) $data['enabled']]);

        return back();
    }

    public function destroy(Request $request, PaymentProvider $provider): RedirectResponse
    {
        $account = $this->account($request, $provider);

        // Anything already paid is recorded before the key is thrown away.
        $this->payments->checkPending($account);
        $account->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':provider disconnected.', ['provider' => $provider->label()])]);

        return back();
    }

    protected function account(Request $request, PaymentProvider $provider): PaymentAccount
    {
        [, $workspace] = $this->workspaceContext($request, 'manage');

        return PaymentAccount::where('workspace_id', $workspace->id)->where('provider', $provider)->firstOrFail();
    }
}
