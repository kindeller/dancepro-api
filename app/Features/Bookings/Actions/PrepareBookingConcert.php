<?php

namespace App\Features\Bookings\Actions;

use App\Features\Bookings\Models\ConcertBookingItem;
use App\Features\Bookings\Support\ConcertBookingItemType;
use App\Features\Concerts\Actions\SaveConcert;
use App\Features\Concerts\Models\Concert;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PrepareBookingConcert
{
    public function __construct(private readonly SaveConcert $save) {}

    public function repair(ConcertBookingItem $item, User $actor): Concert
    {
        return DB::transaction(function () use ($item, $actor): Concert {
            $item = ConcertBookingItem::query()->lockForUpdate()->findOrFail($item->id);
            $event = $item->schedulingEvent;
            $booking = $item->booking;
            if (! $event?->studio_id || $event->event_type->value !== 'concert' || $event->cancelled_at
                || $item->approval_status !== 'approved' || $item->cancelled_at
                || ! $booking || in_array($booking->status->value, ['cancelled', 'declined'], true)
                || ($booking->studio_id && $booking->studio_id !== $event->studio_id)) {
                throw ValidationException::withMessages(['event' => 'Check the approved booking and studio before preparing this event.']);
            }
            if ($item->concert()->onlyTrashed()->exists()) {
                throw ValidationException::withMessages(['event' => 'A deleted record already exists. Review it before restoring access.']);
            }

            return $this->execute($item, $actor);
        });
    }

    public function execute(ConcertBookingItem $item, User $actor): ?Concert
    {
        $studioId = $item->schedulingEvent?->studio_id;
        if (! $studioId || $item->concert) {
            return $item->concert;
        }

        return $this->save->execute([
            'studio_id' => $studioId,
            'concert_booking_item_id' => $item->id,
            'name' => $item->title ?: ($item->item_type === ConcertBookingItemType::DressRehearsal ? 'DR Portraits' : 'Concert').' '.$item->event_date->format('j M Y'),
            'event_date' => $item->event_date,
            'venue_name' => $item->venue_name,
            'status' => 'draft',
            'is_enabled' => false,
            'requires_approval' => $item->item_type === ConcertBookingItemType::Concert && $item->booking->wants_concert_videography,
            'notes' => 'Draft media record prepared from the approved booking.',
        ], $actor);
    }
}
