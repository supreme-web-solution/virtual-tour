<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Mail\ClientMail;
use App\Models\Client;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

/**
 * The agency switching a client's portal on, sharing its link, replacing the
 * link or switching it off.
 */
class ClientPortalController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __invoke(Request $request, Client $client, ActivityLogger $activity): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($client->workspace_id === $workspace->id, 404);

        $action = $request->validate(['action' => ['required', Rule::in(['enable', 'email', 'reset', 'disable'])]])['action'];

        if ($action === 'disable') {
            $client->forceFill(['portal_token' => null])->save();
            $message = __('Portal switched off. The old link no longer works.');
        } elseif ($action === 'reset') {
            $client->forceFill(['portal_token' => Str::random(40)])->save();
            $message = __('New portal link made. The old one no longer works.');
        } elseif ($action === 'enable') {
            $client->ensurePortal();
            $message = __('Portal switched on.');
        } else {
            if (! $client->email) {
                throw ValidationException::withMessages(['action' => __('Add an email address for this client first.')]);
            }

            $client->ensurePortal();
            $body = __("Hi :name,\n\nHere is your private page with your virtual tours, project progress and a place to message us. Keep the link to yourself: anyone with it can see the page.\n\nBest regards,\n:sender", [
                'name' => $client->contact_name ?: $client->name,
                'sender' => "{$user->name}, {$workspace->brandName()}",
            ]);

            try {
                Mail::to($client->email, $client->contact_name ?: $client->name)->send(ClientMail::compose(
                    $workspace, $user, __('Your client page from :agency', ['agency' => $workspace->brandName()]), $body, (string) $client->portalUrl(), __('Open your page'),
                ));
            } catch (Throwable $exception) {
                report($exception);

                throw ValidationException::withMessages(['action' => __('The email could not be sent. Please check the address and try again.')]);
            }

            $message = __('Portal link emailed to :email.', ['email' => $client->email]);
        }

        $activity->log($workspace->id, $user, "client.portal_{$action}", "Client portal ({$action}) for {$client->name}", $client);
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
