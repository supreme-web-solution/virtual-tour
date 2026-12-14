<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Enums\OutreachChannel;
use App\Enums\OutreachKind;
use App\Http\Controllers\Concerns\ResolvesCurrentWorkspace;
use App\Mail\OutreachMail;
use App\Models\CrmActivity;
use App\Models\OutreachSuppression;
use App\Models\Prospect;
use App\Models\ServicePackage;
use App\Models\Workspace;
use App\Services\Agency\CrmTimeline;
use App\Services\Agency\SalesMessageWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

/**
 * Reaching out to a prospect: AI-written drafts, and one-off emails sent
 * from Tourverse with an unsubscribe link.
 */
class OutreachController extends Controller
{
    use ResolvesCurrentWorkspace;

    public function __construct(protected CrmTimeline $timeline) {}

    /**
     * Draft a message with AI. The draft comes back as flash data to edit.
     */
    public function write(Request $request, Prospect $prospect, SalesMessageWriter $writer): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($prospect->workspace_id === $workspace->id, 404);

        $data = $request->validate([
            'kind' => ['required', Rule::enum(OutreachKind::class)],
            'tone' => ['required', Rule::in(SalesMessageWriter::TONES)],
            'package' => ['nullable', 'string', Rule::exists('service_packages', 'ulid')->where('workspace_id', $workspace->id)],
            'extra' => ['nullable', 'string', 'max:500'],
        ]);

        $kind = OutreachKind::from($data['kind']);
        $package = isset($data['package']) ? ServicePackage::where('ulid', $data['package'])->first() : null;

        $draft = $writer->write($workspace, $user, $prospect, $kind, $data['tone'], $package, $data['extra'] ?? '');

        Inertia::flash('draft', [...$draft, 'kind' => $kind->value]);

        return back();
    }

    /**
     * Send one email to the prospect, then log it on the timeline.
     */
    public function email(Request $request, Prospect $prospect): RedirectResponse
    {
        [$user, $workspace] = $this->workspaceContext($request, 'edit');
        abort_unless($prospect->workspace_id === $workspace->id, 404);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
        ]);

        if (! $prospect->email) {
            throw ValidationException::withMessages(['body' => __('Add an email address for this prospect first.')]);
        }

        if (OutreachSuppression::blocks($workspace->id, $prospect->email)) {
            throw ValidationException::withMessages(['body' => __('This address unsubscribed from your emails, so it can\'t be emailed from Tourverse.')]);
        }

        $limit = (int) config('agency.outreach.daily_email_limit');
        $sentToday = CrmActivity::where('workspace_id', $workspace->id)->where('type', ActivityType::Email)->where('created_at', '>=', now()->startOfDay())->count();

        if ($sentToday >= $limit) {
            throw ValidationException::withMessages(['body' => __('You have sent :limit emails today, the daily limit. Copy the message into your own email instead, or send it tomorrow.', ['limit' => $limit])]);
        }

        $agencyName = $workspace->brand()['display_name'] ?: $workspace->name;

        try {
            Mail::to($prospect->email, $prospect->contact_name ?: $prospect->name)->send(new OutreachMail(
                agencyName: $agencyName,
                replyToEmail: $user->email,
                replyToName: "{$user->name} ({$agencyName})",
                emailSubject: $data['subject'],
                messageBody: $data['body'],
                unsubscribeUrl: $this->unsubscribeUrl($workspace, $prospect->email),
            ));
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['body' => __('The email could not be sent. Please check the address and try again.')]);
        }

        $this->timeline->record($prospect, ActivityType::Email, $user, [
            'channel' => OutreachChannel::Email->value,
            'subject' => $data['subject'],
            'body' => $data['body'],
            'meta' => ['to' => $prospect->email],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Email sent to :email. Replies go to :reply.', ['email' => $prospect->email, 'reply' => $user->email])]);

        return back();
    }

    public static function unsubscribeUrl(Workspace $workspace, string $email): string
    {
        return route('outreach.unsubscribe', Crypt::encryptString(json_encode([
            'w' => $workspace->id,
            'e' => mb_strtolower(trim($email)),
        ], JSON_THROW_ON_ERROR)));
    }
}
