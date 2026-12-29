<?php

namespace App\Features\SupportAccess\Services;

use App\Models\User;
use Illuminate\Http\Request;

class SupportAccessRoutes
{
    public function allows(Request $request, User $target): bool
    {
        // Fail closed: new routes never become support-accessible by accident.
        if ($request->routeIs('customer.profile.store', 'crew.profile.update')) {
            if ($request->has('email') && $request->input('email') !== $target->email) {
                return false;
            }
            if (($request->filled('password') || $request->filled('current_password') || $request->hasAny(['bank_account_name', 'bank_name', 'bank_bsb', 'bank_account_number', 'abn']))) {
                return false;
            }
        }

        return $request->routeIs(
            'studios.cover', 'concerts.cover', 'concerts.show', 'concerts.program',
            'concerts.media.playback', 'concerts.media.stream',
            'customer.media.library.show', 'customer.media.library.thumbnail',
            'customer.studio-bookings.previous', 'customer.studio-bookings.submission', 'customer.studio-bookings.draft',
            'studio-event-files.download', 'concert-editing.download',
            'customer.concert-review.show', 'customer.concert-review.video',
            'website.home', 'website.about', 'website.services', 'website.help', 'website.detail',
            'customer.family.store',
            'customer.profile.edit', 'customer.profile.store', 'customer.profile.studio', 'customer.profile.studios.search',
            'customer.media.help', 'customer.media.index', 'customer.media.favourites', 'customer.media.cart',
            'customer.media.concerts.store', 'customer.media.recommendations.thumbnail',
            'customer.competitions.index', 'customer.competitions.store', 'customer.competitions.show',
            'customer.competitions.cart', 'customer.competitions.favourites', 'customer.competitions.dancers',
            'customer.competitions.studios', 'customer.competitions.improvisation', 'customer.competitions.image',
            'customer.competitions.selections.store', 'customer.competitions.selections.photos.store',
            'customer.concerts.photos.show', 'customer.concerts.photos.image',
            'customer.concerts.photos.selections.store', 'customer.concerts.photos.cart',
            'customer.messages.index', 'customer.messages.show', 'customer.messages.attachment',
            'customer.messages.read', 'customer.messages.store', 'customer.messages.reply',
            'customer.studio-hub', 'customer.studio-communications.index', 'customer.studio-communications.store',
            'customer.studio-communications.read', 'customer.studio-communications.attachments.show',
            'customer.studio-events.seats.store', 'customer.studio-events.requirements.store',
            'customer.studio-events.files.store', 'customer.studio-events.booking-changes.store',
            'customer.studio-bookings.index', 'customer.studio-bookings.show', 'customer.studio-bookings.families',
            'customer.verification.notice', 'customer.onboarding.edit',
            'crew.availability.index', 'crew.availability.store', 'crew.availability.clear',
            'crew.notifications.read', 'crew.assignments.acknowledge', 'crew.assignments.show',
            'crew.assignments.checklist.toggle', 'crew.profile.edit', 'crew.profile.update',
            'crew.editing.index', 'crew.editing.show', 'crew.editing.update',
            'crew.help.index', 'crew.help.resources.file', 'crew.directory.index'
        );
    }
}
