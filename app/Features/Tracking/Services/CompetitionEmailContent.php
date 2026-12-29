<?php

namespace App\Features\Tracking\Services;

use App\Features\Scheduling\Models\SchedulingEvent;

class CompetitionEmailContent
{
    public function data(SchedulingEvent $event, string $audience, bool $opening, string $open, ?string $unsubscribe = null, array $organiser = []): array
    {
        return compact('event', 'audience', 'opening', 'open', 'unsubscribe', 'organiser') + [
            'help' => route('website.help'), 'account' => url('/register'), 'media' => route('customer.media.index', ['tab' => 'events']),
            'licences' => route('website.detail', ['websiteSlug' => 'terms', 'tab' => 'licences']),
        ];
    }

    public function subject(SchedulingEvent $event, bool $opening): string
    {
        return $event->name.($opening ? ' — your DancePro gallery is opening' : ' — all media is ready to view and order');
    }
}
