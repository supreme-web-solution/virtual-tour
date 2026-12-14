<?php

namespace App\Notifications;

use App\Enums\ProposalStatus;
use App\Models\Proposal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProposalAnsweredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Proposal $proposal) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $proposal = $this->proposal;
        $business = $proposal->subject()->name ?? $proposal->recipient_name ?? __('The business');

        if ($proposal->status === ProposalStatus::Accepted) {
            return (new MailMessage)
                ->subject(__(':business accepted your proposal', ['business' => $business]))
                ->greeting(__('Proposal accepted'))
                ->line(__(':name accepted ":title" for :business.', ['name' => $proposal->accepted_by, 'title' => $proposal->title, 'business' => $business]))
                ->line(__(':business is now one of your clients.', ['business' => $business]))
                ->action(__('View proposal'), route('proposals.edit', $proposal));
        }

        $message = (new MailMessage)
            ->subject(__(':business declined your proposal', ['business' => $business]))
            ->greeting(__('Proposal declined'))
            ->line(__(':business declined ":title".', ['business' => $business, 'title' => $proposal->title]));

        if ($proposal->decline_reason) {
            $message->line(__('Their reason: :reason', ['reason' => str($proposal->decline_reason)->limit(500)]));
        }

        return $message->action(__('View proposal'), route('proposals.edit', $proposal));
    }
}
