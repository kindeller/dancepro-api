<?php

namespace App\Features\Customers\Notifications;

use App\Features\Tracking\Services\EmailBranding;
use App\Features\Tracking\Services\EmailContentFormatter;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerAccountMessage extends Notification
{
    use Queueable;

    public function __construct(private readonly string $subject, private readonly string $body, private readonly ?string $conversationUuid = null, private readonly bool $gallery = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = [
            'subject' => $this->subject,
            'firstName' => $notifiable->emailGreetingName(),
            'body' => $this->body,
            'bodyHtml' => app(EmailContentFormatter::class)->html($this->body),
            'accountUrl' => $this->conversationUuid ? route('customer.messages.show', $this->conversationUuid)
                : route('customer.media.index', $this->gallery ? ['tab' => 'gallery'] : []),
            'accountLabel' => $this->conversationUuid ? 'Read and reply' : ($this->gallery ? 'Open My Gallery' : 'Open your DancePro account'),
            'accountDescription' => $this->gallery ? 'Sign in with the account that received this email to access your media.' : 'Sign in to view your account update.',
        ];

        return (new MailMessage)->subject($this->subject)
            ->view(['html' => 'emails.tracking.concert-message', 'text' => 'emails.customers.account-message-text'], $data + [
                'branding' => app(EmailBranding::class)->for(null),
                'messageHtml' => view('emails.customers.account-message-content', $data)->render(),
                'openTrackingUrl' => null,
            ]);
    }
}
