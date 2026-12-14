<?php

namespace App\Http\Controllers;

use App\Models\OutreachSuppression;
use App\Models\Workspace;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lets someone who received an agency's outreach email stop further emails.
 * Opening the link shows a confirmation button (so link scanners don't
 * unsubscribe people); mail apps' one-click unsubscribe posts directly.
 */
class UnsubscribeController extends Controller
{
    public function show(string $token): Response
    {
        [$workspace, $email] = $this->decode($token);

        return Inertia::render('public/Unsubscribe', [
            'agency' => $workspace->brand()['display_name'] ?: $workspace->name,
            'email' => $email,
            'done' => OutreachSuppression::blocks($workspace->id, $email),
            'token' => $token,
        ]);
    }

    public function store(Request $request, string $token): HttpResponse|RedirectResponse
    {
        [$workspace, $email] = $this->decode($token);

        OutreachSuppression::firstOrCreate(
            ['workspace_id' => $workspace->id, 'email' => $email],
            ['reason' => 'unsubscribed'],
        );

        // The confirmation page reloads; a mail app's one-click request just needs a 200.
        return $request->header('X-Inertia') ? back() : response(__('You have been unsubscribed.'));
    }

    /**
     * @return array{0: Workspace, 1: string}
     */
    protected function decode(string $token): array
    {
        try {
            $data = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(404);
        }

        $workspace = is_array($data) && is_int($data['w'] ?? null) ? Workspace::find($data['w']) : null;
        abort_if($workspace === null || ! is_string($data['e'] ?? null), 404);

        return [$workspace, $data['e']];
    }
}
