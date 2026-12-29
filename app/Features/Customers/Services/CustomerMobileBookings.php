<?php

namespace App\Features\Customers\Services;

use App\Features\Bookings\Models\ConcertBooking;
use App\Features\Bookings\Services\ConcertBookingPrefill;
use App\Features\Bookings\Services\StudioBookingDrafts;
use App\Features\Bookings\Services\StudioBookingPlans;
use App\Features\Bookings\Support\ConcertBookingRequirements;
use App\Features\Scheduling\Models\EventTypeDefinition;
use App\Features\Studios\Models\Studio;
use App\Features\Venues\Models\Venue;
use App\Models\User;

class CustomerMobileBookings
{
    public function __construct(private readonly StudioBookingPlans $plans, private readonly StudioBookingDrafts $drafts, private readonly ConcertBookingPrefill $prefill) {}

    public function page(User $user, Studio $studio): array
    {
        $p = $this->prefill->forUser($user, $studio->uuid);
        $draft = $p['bookingDraft'];
        $types = EventTypeDefinition::where('is_active', true)->where('system_category', 'concert')->orderBy('name')->get();
        $draftData = $draft?->data;
        if ($draftData) {
            $draftData['items'] = collect($draftData['items'] ?? [])->map(function ($item) use ($types) {
                $item['event_type_uuid'] = $types->firstWhere('id', $item['event_type_definition_id'] ?? null)?->uuid;
                unset($item['event_type_definition_id']);

                return $item;
            })->all();
        }

        return ['prefill' => $p['prefill'], 'draft' => $draft ? ['uuid' => $draft->uuid, 'version' => $draft->version, 'data' => $draftData] : null,
            'event_types' => $types->map(fn ($t) => ['uuid' => $t->uuid, 'name' => $t->name, 'code' => $t->code])->all(),
            'venues' => Venue::orderBy('name')->get()->map(fn ($v) => ['uuid' => $v->uuid, 'name' => $v->name])->all(),
            'requirements' => ConcertBookingRequirements::all(),
            'bookings' => CustomerMobilePagination::page($this->plans->forStudio($user, $studio), fn ($b) => ['uuid' => $b->uuid, 'status' => $b->status->value, 'submitted_at' => $b->created_at?->toIso8601String(), 'url' => route('api.v1.customer.studio-bookings.show', [$studio, $b])])];
    }

    public function show(User $user, Studio $studio, ConcertBooking $booking): array
    {
        $booking->refresh();
        $receipt = $this->plans->receipt($user, $studio, $booking);

        return ['uuid' => $booking->uuid, 'status' => $booking->status->value, 'submitted' => $receipt,
            'current' => $this->plans->timeline($user, $studio, $booking), 'final_family_count' => $booking->final_family_count,
            'family_count_confirmed_at' => $booking->family_count_confirmed_at?->toIso8601String()];
    }
}
