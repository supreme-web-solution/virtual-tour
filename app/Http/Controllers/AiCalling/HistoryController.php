<?php

namespace App\Http\Controllers\AiCalling;

use App\Models\Prospect;
use App\Models\VoiceCallSession;
use App\Models\Workspace;
use App\Services\Voice\VoiceCallSync;
use App\Services\Voice\VoiceRecording;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

use function Illuminate\Support\defer;

// defer() is imported by name above: a server extension can define its own global defer(), which kills the request.
class HistoryController extends AiCallingController
{
    public function index(Request $request, Workspace $currentWorkspace): Response
    {
        $outcome = $request->query('outcome');
        $prospectUlid = is_string($request->query('prospect')) ? $request->query('prospect') : null;
        $prospectId = $prospectUlid ? (int) Prospect::query()->where('workspace_id', $currentWorkspace->id)->where('ulid', $prospectUlid)->value('id') : 0;

        // Pick up results that were never pushed to us, without delaying the page.
        if (cache()->add("ai_calling.sync.{$currentWorkspace->id}", true, 20)) {
            defer(fn () => app(VoiceCallSync::class)->syncPending($currentWorkspace->id));
        }

        $sessions = VoiceCallSession::query()
            // Transcripts are long and rarely read, so the list only asks whether there is one.
            ->select(['id', 'idempotency_key', 'contact_id', 'agent_id', 'campaign_id', 'agent_version', 'to_number', 'status', 'outcome', 'duration_seconds', 'interest_score', 'summary', 'analysis', 'followups', 'recording_url', 'created_at'])
            ->selectRaw("case when transcript is null or transcript = '' then 0 else 1 end as has_transcript")
            ->where('workspace_id', $currentWorkspace->id)
            ->when($outcome, fn ($q) => $q->where('outcome', $outcome))
            ->when($prospectId, fn ($q) => $q->whereHas('contact', fn ($q) => $q->where('prospect_id', $prospectId)))
            ->with(['contact:id,name,prospect_id', 'contact.prospect:id,ulid', 'agent:id,name,template', 'campaign:id,name'])
            ->latest()
            ->latest('id')
            ->paginate(self::PER_PAGE['history'])
            ->withQueryString()
            ->through(fn (VoiceCallSession $s) => [
                'id' => $s->id,
                'is_test' => $s->isTest(),
                'contact' => $s->contact?->name ?: $s->to_number,
                'prospect_id' => $s->contact?->prospect?->ulid,
                'phone' => $s->to_number,
                'agent' => $s->agent?->name,
                'agent_template' => $s->agent?->template,
                'agent_version' => $s->agent_version,
                'campaign' => $s->campaign?->name,
                'status' => $s->status,
                'outcome' => $s->outcome,
                'duration_seconds' => $s->duration_seconds,
                'interest_score' => $s->interest_score,
                'summary' => $s->summary,
                'next_action' => data_get($s->analysis, 'next_action'),
                'main_problem' => data_get($s->analysis, 'main_problem'),
                'objections' => data_get($s->analysis, 'objections'),
                'email_heard' => data_get($s->analysis, 'email_address'),
                'callback_time' => data_get($s->analysis, 'callback_time'),
                'preview_sent' => isset($s->followups['preview_sent']),
                // The audio is played through the app; where it is stored stays private.
                'has_recording' => filled($s->recording_url),
                // Fetched when the call is opened.
                'has_transcript' => (bool) $s->getAttribute('has_transcript'),
                'created_at' => $s->created_at?->toIso8601String(),
            ]);

        return Inertia::render('ai-calling/History', ['sessions' => $sessions, 'outcome' => $outcome, 'prospect' => $prospectId ? $prospectUlid : null]);
    }

    public function transcript(Workspace $currentWorkspace, int $session): JsonResponse
    {
        $record = VoiceCallSession::query()->where('workspace_id', $currentWorkspace->id)->findOrFail($session);

        return response()->json(['transcript' => (string) $record->transcript]);
    }

    /** The audio of one call, to play or (with ?download=1) to keep. */
    public function recording(Request $request, Workspace $currentWorkspace, int $session, VoiceRecording $recordings): StreamedResponse
    {
        $record = VoiceCallSession::query()->where('workspace_id', $currentWorkspace->id)->findOrFail($session);
        // Players ask for one part at a time, which is what makes skipping work.
        $range = (string) $request->header('Range');
        $audio = $recordings->open($record, preg_match('/^bytes=\d*-\d*$/', $range) ? $range : null);
        abort_if($audio === null, 404);

        $body = $audio->toPsrResponse()->getBody();
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response()->stream(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(65536);
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }
        }, $audio->status(), array_filter([
            'Content-Type' => 'audio/wav',
            'Content-Length' => $audio->header('Content-Length'),
            'Content-Range' => $audio->header('Content-Range'),
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, max-age=3600',
            'Content-Disposition' => "{$disposition}; filename=\"call-{$record->id}.wav\"",
        ]));
    }
}
