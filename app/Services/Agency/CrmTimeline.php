<?php

namespace App\Services\Agency;

use App\Enums\ActivityType;
use App\Enums\ProspectStage;
use App\Models\Client;
use App\Models\CrmActivity;
use App\Models\Prospect;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Writes and reads prospect and client timelines. Reaching out to a new
 * prospect moves it to "contacted", and every stage change is recorded.
 */
class CrmTimeline
{
    /**
     * @param  array{channel?: string|null, subject?: string|null, body?: string|null, meta?: array<string, mixed>|null, occurred_at?: CarbonInterface|null}  $details
     */
    public function record(Prospect|Client $subject, ActivityType $type, ?User $user, array $details = []): CrmActivity
    {
        return DB::transaction(function () use ($subject, $type, $user, $details): CrmActivity {
            $activity = new CrmActivity([
                'type' => $type,
                'channel' => $details['channel'] ?? null,
                'subject' => $details['subject'] ?? null,
                'body' => $details['body'] ?? null,
                'meta' => $details['meta'] ?? null,
                'occurred_at' => $details['occurred_at'] ?? now(),
            ]);
            $activity->workspace_id = $subject->workspace_id;
            $activity->user_id = $user?->id;

            if ($subject instanceof Prospect) {
                $activity->prospect_id = $subject->id;
                $activity->client_id = $subject->client_id;
            } else {
                $activity->client_id = $subject->id;
            }

            $activity->save();

            if ($subject instanceof Prospect && $type->isContact()) {
                if ($subject->last_contacted_at === null || $subject->last_contacted_at->lt($activity->occurred_at)) {
                    $subject->forceFill(['last_contacted_at' => $activity->occurred_at])->save();
                }

                if ($subject->stage === ProspectStage::New) {
                    $this->changeStage($subject, ProspectStage::Contacted, $user);
                }
            }

            return $activity;
        });
    }

    /**
     * Move a prospect to another stage and note it in the timeline.
     */
    public function changeStage(Prospect $prospect, ProspectStage $stage, ?User $user): bool
    {
        $from = $prospect->stage;

        if ($from === $stage) {
            return false;
        }

        $prospect->forceFill(['stage' => $stage])->save();

        $this->record($prospect, ActivityType::StageChange, $user, [
            'meta' => ['from' => $from->value, 'to' => $stage->value, 'from_label' => $from->label(), 'to_label' => $stage->label()],
        ]);

        return true;
    }

    /**
     * Latest first. A client's timeline includes its history as a prospect.
     *
     * @return Builder<CrmActivity>
     */
    public function for(Prospect|Client $subject): Builder
    {
        $query = CrmActivity::query()->where('workspace_id', $subject->workspace_id)->with('user:id,name');

        if ($subject instanceof Prospect) {
            $query->where('prospect_id', $subject->id);
        } else {
            $prospectId = $subject->prospect?->id;
            $query->where(fn (Builder $inner) => $inner->where('client_id', $subject->id)
                ->when($prospectId, fn (Builder $either) => $either->orWhere('prospect_id', $prospectId)));
        }

        return $query->latest('occurred_at')->latest('id');
    }
}
