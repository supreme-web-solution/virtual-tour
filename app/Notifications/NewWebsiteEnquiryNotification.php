<?php

namespace App\Notifications;

use App\Models\WebsiteEnquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewWebsiteEnquiryNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public WebsiteEnquiry $enquiry) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $enquiry = $this->enquiry;
        $isBooking = $enquiry->kind === 'booking';

        $message = (new MailMessage)
            ->subject($isBooking ? "New tour booking request from {$enquiry->name}" : "New website enquiry from {$enquiry->name}")
            ->greeting($isBooking ? 'New booking request' : 'New website enquiry')
            ->line($isBooking ? "{$enquiry->name} wants to book a virtual tour shoot." : "{$enquiry->name} sent a message from your agency website.")
            ->line("Email: {$enquiry->email}");

        foreach (['phone' => 'Phone', 'company' => 'Business', 'location' => 'Location'] as $field => $label) {
            if ($enquiry->{$field}) {
                $message->line("{$label}: {$enquiry->{$field}}");
            }
        }

        if ($enquiry->preferred_date) {
            $message->line('Preferred date: '.$enquiry->preferred_date->toFormattedDateString());
        }

        if ($enquiry->message) {
            $message->line('Message: '.str($enquiry->message)->limit(500));
        }

        return $message
            ->action('View enquiries', route('website.edit', ['tab' => 'enquiries']))
            ->replyTo($enquiry->email, $enquiry->name);
    }
}
