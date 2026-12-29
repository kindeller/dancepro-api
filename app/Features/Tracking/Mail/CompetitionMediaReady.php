<?php

namespace App\Features\Tracking\Mail;

use App\Features\Tracking\Models\CompetitionMediaDelivery;
use App\Features\Tracking\Services\CompetitionMediaCommunications;
use App\Features\Tracking\Services\EmailBranding;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CompetitionMediaReady extends Mailable
{
    public function __construct(public readonly CompetitionMediaDelivery $delivery) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->delivery->subject);
    }

    public function content(): Content
    {
        $data = app(CompetitionMediaCommunications::class)->content($this->delivery->event, $this->delivery->audience, $this->delivery);

        return new Content(view: 'emails.tracking.concert-message', text: 'emails.competitions.media-text', with: $data + [
            'branding' => app(EmailBranding::class)->for($this->delivery->sent_by_user_id),
            'messageHtml' => view('emails.competitions.media-content', $data)->render(), 'accountUrl' => null, 'openTrackingUrl' => null]);
    }
}
