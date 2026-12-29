<?php

namespace App\Features\Reporting\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Customers\Models\MediaAccessCodeFailure;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\Studio;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MediaAccessCodeReport
{
    public function report(array $filters): LengthAwarePaginator
    {
        $report = MediaAccessCodeFailure::query()->with('user')->where('expires_at', '>', now())
            ->whereHas('user', fn ($query) => $query->whereNull('anonymized_at')->whereNull('merged_into_user_id'))
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('occurred_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('occurred_at', '<=', $date))
            ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('scope', $kind))
            ->when($filters['customer'] ?? null, fn ($query, $term) => $query->whereHas('user', fn ($users) => $users->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%'))))
            ->latest('occurred_at')->paginate(50)->withQueryString();
        $events = SchedulingEvent::whereIn('uuid', $report->pluck('event_uuid')->filter())->pluck('name', 'uuid');
        $concerts = Concert::whereIn('uuid', $report->pluck('event_uuid')->filter())->pluck('name', 'uuid');
        $studios = Studio::whereIn('uuid', $report->pluck('studio_uuid')->filter())->pluck('name', 'uuid');

        return $report->through(function ($failure) use ($events, $concerts, $studios) {
            $failure->event_name = $failure->scope === 'competition' ? $events->get($failure->event_uuid) : $concerts->get($failure->event_uuid);
            $failure->studio_name = $studios->get($failure->studio_uuid);

            return $failure;
        });
    }
}
