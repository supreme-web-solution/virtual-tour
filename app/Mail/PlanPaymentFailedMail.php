<?php

namespace App\Mail;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a workspace owner that the monthly charge failed and by when to fix it.
 */
class PlanPaymentFailedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Subscription $subscription) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Your :app payment did not go through', ['app' => config('app.name')]));
    }

    public function content(): Content
    {
        $deadline = $this->subscription->grace_ends_at?->toFormattedDateString();

        return new Content(htmlString: '<p>'.e(__("We could not take this month's payment for your :plan plan.", ['plan' => $this->subscription->plan->name])).'</p>'
            .'<p>'.e(__('Please update your card by :date to keep your plan.', ['date' => $deadline])).'</p>'
            .'<p><a href="'.e(route('billing.index')).'">'.e(__('Update your card')).'</a></p>');
    }
}
