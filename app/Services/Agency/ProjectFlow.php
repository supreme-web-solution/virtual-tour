<?php

namespace App\Services\Agency;

use App\Enums\ActivityType;
use App\Enums\ProjectStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectMessage;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\ClientActivityNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moves a client project along: created from an accepted proposal or by
 * hand, sent for review, approved or sent back by the client, and delivered.
 */
class ProjectFlow
{
    public function __construct(protected CrmTimeline $timeline) {}

    /**
     * The project for an accepted proposal, created once.
     */
    public function fromProposal(Proposal $proposal): ?Project
    {
        $client = $proposal->client;

        if ($client === null) {
            return null;
        }

        $existing = Project::where('proposal_id', $proposal->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        $project = new Project([
            'title' => Str::limit(__('Virtual tour for :name', ['name' => $client->name]), 160, ''),
            'assignee_id' => $proposal->user_id,
            'deliverables' => array_map(fn (string $line): array => ['label' => $line, 'url' => null, 'done' => false], $proposal->sections()['deliverables']),
        ]);
        $project->forceFill([
            'workspace_id' => $proposal->workspace_id,
            'client_id' => $client->id,
            'proposal_id' => $proposal->id,
            'status' => ProjectStatus::AwaitingPayment,
        ])->save();

        return $project;
    }

    public function changeStatus(Project $project, ProjectStatus $status): void
    {
        $project->forceFill([
            'status' => $status,
            'delivered_at' => $status === ProjectStatus::Delivered ? ($project->delivered_at ?? now()) : null,
        ])->save();
    }

    /**
     * Show the work to the client and ask them to approve it. Any earlier
     * approval no longer counts.
     */
    public function requestReview(Project $project): void
    {
        $project->forceFill([
            'status' => ProjectStatus::ClientReview,
            'review_requested_at' => now(),
            'approved_at' => null,
            'approved_by' => null,
            'delivered_at' => null,
        ])->save();
    }

    public function approve(Project $project, string $name): void
    {
        DB::transaction(function () use ($project, $name): void {
            $project->forceFill(['approved_at' => now(), 'approved_by' => $name])->save();
            $this->message($project, $name, 'approval', __('Approved.'), fromClient: true);
            $this->timeline->record($project->client, ActivityType::ClientApproved, null, ['body' => __(':name approved ":title"', ['name' => $name, 'title' => $project->title])]);
        });

        $this->tellAgency($project, __(':client approved ":title"', ['client' => $project->client->name, 'title' => $project->title]), [
            __(':name approved the work. You can publish and deliver it now.', ['name' => $name]),
        ]);
    }

    public function requestChanges(Project $project, string $name, string $details): void
    {
        DB::transaction(function () use ($project, $name, $details): void {
            $this->changeStatus($project, ProjectStatus::Revisions);
            $this->message($project, $name, 'revision', $details, fromClient: true);
            $this->timeline->record($project->client, ActivityType::RevisionRequested, null, ['body' => $details]);
        });

        $this->tellAgency($project, __(':client asked for changes to ":title"', ['client' => $project->client->name, 'title' => $project->title]), [(string) Str::limit($details, 500)]);
    }

    public function clientComment(Project $project, string $name, string $body): void
    {
        $this->message($project, $name, 'comment', $body, fromClient: true);
        $this->tellAgency($project, __('New message from :client', ['client' => $project->client->name]), [(string) Str::limit($body, 500)]);
    }

    public function reply(Project $project, User $user, string $body): ProjectMessage
    {
        return $this->message($project, $user->name, 'comment', $body, fromClient: false, user: $user);
    }

    /**
     * The client asks for new work from their portal.
     */
    public function requestProject(Client $client, string $name, string $details): void
    {
        $this->timeline->record($client, ActivityType::ProjectRequest, null, ['body' => $details, 'meta' => ['from' => $name]]);

        $owner = $client->workspace->owner;
        rescue(fn () => $owner->notify(new ClientActivityNotification(
            __(':client wants a new project', ['client' => $client->name]),
            [__(':name sent this from the client portal:', ['name' => $name]), (string) Str::limit($details, 800)],
            route('clients.show', $client),
        )));
    }

    protected function message(Project $project, string $author, string $kind, string $body, bool $fromClient, ?User $user = null): ProjectMessage
    {
        return $project->messages()->create([
            'user_id' => $user?->id,
            'from_client' => $fromClient,
            'author_name' => Str::limit($author, 120, ''),
            'kind' => $kind,
            'body' => $body,
        ]);
    }

    /**
     * Tell the person working on the project, or the owner. Mail problems
     * must never break the client's action.
     *
     * @param  list<string>  $lines
     */
    protected function tellAgency(Project $project, string $subject, array $lines): void
    {
        $recipient = $project->assignee ?? $project->workspace->owner;

        rescue(fn () => $recipient->notify(new ClientActivityNotification($subject, $lines, route('projects.show', $project))));
    }
}
