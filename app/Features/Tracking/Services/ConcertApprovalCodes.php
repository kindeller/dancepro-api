<?php

namespace App\Features\Tracking\Services;

use App\Features\Concerts\Actions\ManageConcertCodeGroup;
use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Models\ConcertCodeGroup;
use App\Features\Concerts\Models\ConcertCodeGroupChange;
use App\Features\Customers\Services\StudioHubLoginCodes;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConcertApprovalCodes
{
    public function assign(Collection $events, User $actor, ?string $requestedCode): array
    {
        $concerts = Concert::whereIn('id', $events->map(fn ($event) => $event->concertBookingItem->concert->id))
            ->with('codeGroup')->orderBy('id')->lockForUpdate()->get();
        $existingIds = $concerts->pluck('concert_code_group_id')->filter()->unique();
        $existing = ConcertCodeGroup::whereIn('id', $existingIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $oldCode = $existingIds->count() === 1
            ? app(StudioHubLoginCodes::class)->video($concerts->firstWhere('concert_code_group_id', $existingIds->first()), $events->first()->studio)['value'] ?? null
            : null;
        $code = filled($requestedCode) ? strtoupper(trim($requestedCode)) : ($oldCode ?: Str::upper(Str::random(8)));
        $manager = app(ManageConcertCodeGroup::class);
        $snapshots = [];
        foreach ($concerts->groupBy(fn ($concert) => $concert->event_date->year) as $year => $yearConcerts) {
            $ids = $yearConcerts->pluck('concert_code_group_id')->filter()->unique();
            $group = $ids->count() === 1 && $yearConcerts->every(fn ($concert) => $concert->concert_code_group_id === $ids->first())
                ? $existing->get($ids->first()) : null;
            if ($group) {
                if (! $group->matches($code)) {
                    if ($group->released_at || $group->concerts()->whereNotIn('id', $concerts->pluck('id'))->exists()) {
                        throw ValidationException::withMessages(['video_access_code' => 'An existing code group is released or contains other concerts. Keep its current code or manage its group separately.']);
                    }
                    $manager->rotate($group, $actor, ['version' => $group->version, 'code' => $code]);
                    $group->refresh();
                }
            } else {
                foreach ($ids as $id) {
                    $old = $existing->get($id);
                    if ($old->released_at || $old->concerts()->whereNotIn('id', $concerts->pluck('id'))->exists()) {
                        throw ValidationException::withMessages(['video_access_code' => 'These concerts belong to an existing released or wider code group. Review their groups before assigning a shared 3.5 code.']);
                    }
                    $old->increment('version');
                    ConcertCodeGroupChange::create(['concert_code_group_id' => $old->id, 'actor_user_id' => $actor->id,
                        'action' => 'approval_group_reassigned', 'version' => $old->version, 'created_at' => now()]);
                }
                Concert::whereIn('id', $yearConcerts->pluck('id'))->update(['concert_code_group_id' => null]);
                $group = $manager->create($events->first()->studio, $actor, ['year' => $year,
                    'name' => 'Review '.$events->first()->uuid.' '.$year.' '.Str::lower(Str::random(6)), 'code' => $code,
                    'concert_uuids' => $yearConcerts->pluck('uuid')->all()]);
            }
            $snapshots[] = ['id' => $group->id, 'version' => $group->version, 'concert_ids' => $yearConcerts->pluck('id')->all()];
        }

        return $snapshots;
    }

    public function current(array $snapshots): bool
    {
        foreach ($snapshots as $snapshot) {
            $group = ConcertCodeGroup::find($snapshot['id']);
            if (! $group || $group->version !== $snapshot['version']
                || Concert::whereIn('id', $snapshot['concert_ids'])->where('concert_code_group_id', $group->id)->count() !== count($snapshot['concert_ids'])) {
                return false;
            }
        }

        return $snapshots !== [];
    }
}
