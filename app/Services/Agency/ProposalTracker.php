<?php

namespace App\Services\Agency;

use App\Enums\ActivityType;
use App\Enums\ProposalStatus;
use App\Enums\ProspectStage;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\ProposalAnsweredNotification;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Follows a proposal through sent, viewed and answered, keeping the
 * prospect's or client's timeline up to date.
 */
class ProposalTracker
{
    public function __construct(
        protected CrmTimeline $timeline,
        protected ProspectConverter $converter,
        protected ActivityLogger $activity,
        protected ProjectFlow $projects,
    ) {}

    /**
     * Mark the proposal as out with the business (by email or a shared link).
     */
    public function sent(Proposal $proposal, User $user, string $how): void
    {
        $firstTime = $proposal->status === ProposalStatus::Draft;

        if ($firstTime || $proposal->currentStatus() === ProposalStatus::Expired) {
            $proposal->forceFill(['status' => ProposalStatus::Sent, 'sent_at' => now()])->save();
        }

        if ($firstTime || $how === 'email') {
            $this->note($proposal, ActivityType::ProposalSent, $user, $how === 'email'
                ? __('Emailed ":title" to :email', ['title' => $proposal->title, 'email' => $proposal->recipient_email])
                : __('Shared the link to ":title"', ['title' => $proposal->title]));
        }

        $prospect = $proposal->prospect;

        if ($prospect !== null) {
            $prospect->forceFill(['last_contacted_at' => now()])->save();

            if (in_array($prospect->stage, [ProspectStage::New, ProspectStage::Contacted, ProspectStage::Responded, ProspectStage::Qualified], true)) {
                $this->timeline->changeStage($prospect, ProspectStage::ProposalSent, $user);
            }
        }
    }

    /**
     * The business opened the public link.
     */
    public function viewed(Proposal $proposal): void
    {
        if ($proposal->status === ProposalStatus::Draft) {
            return;
        }

        $first = $proposal->first_viewed_at === null;
        $proposal->forceFill([
            'status' => $proposal->status === ProposalStatus::Sent ? ProposalStatus::Viewed : $proposal->status,
            'first_viewed_at' => $proposal->first_viewed_at ?? now(),
            'last_viewed_at' => now(),
            'view_count' => $proposal->view_count + 1,
        ])->save();

        if ($first) {
            $this->note($proposal, ActivityType::ProposalViewed, null, __('Opened ":title"', ['title' => $proposal->title]));
        }
    }

    /**
     * The business accepted: they become a client, and the agency hears about it.
     */
    public function accept(Proposal $proposal, string $name): void
    {
        DB::transaction(function () use ($proposal, $name): void {
            $proposal->forceFill([
                'status' => ProposalStatus::Accepted,
                'responded_at' => now(),
                'accepted_by' => $name,
            ])->save();

            if ($proposal->prospect !== null) {
                $client = $this->converter->convert($proposal->prospect, null);
                $proposal->forceFill(['client_id' => $client->id])->save();
                $proposal->setRelation('client', $client);
            }

            $this->projects->fromProposal($proposal);

            $this->note($proposal, ActivityType::ProposalAccepted, null, __(':name accepted ":title"', ['name' => $name, 'title' => $proposal->title]));
        });

        $this->activity->log($proposal->workspace_id, null, 'proposal.accepted', "Proposal \"{$proposal->title}\" was accepted", $proposal);
        $this->notifyAgency($proposal);
    }

    public function decline(Proposal $proposal, ?string $reason): void
    {
        $proposal->forceFill([
            'status' => ProposalStatus::Declined,
            'responded_at' => now(),
            'decline_reason' => $reason,
        ])->save();

        $this->note($proposal, ActivityType::ProposalDeclined, null, $reason ?: __('Declined ":title"', ['title' => $proposal->title]));
        $this->notifyAgency($proposal);
    }

    protected function note(Proposal $proposal, ActivityType $type, ?User $user, string $body): void
    {
        $subject = $proposal->prospect ?? $proposal->client;

        if ($subject !== null) {
            $this->timeline->record($subject, $type, $user, ['body' => $body, 'meta' => ['proposal' => $proposal->ulid]]);
        }
    }

    /**
     * Tell whoever wrote the proposal (or the owner). Mail problems must never
     * break the business's answer.
     */
    protected function notifyAgency(Proposal $proposal): void
    {
        $recipient = $proposal->user ?? $proposal->workspace->owner;

        rescue(fn () => $recipient->notify(new ProposalAnsweredNotification($proposal)));
    }
}
