<?php

namespace App\Features\Customers\Actions;

use App\Features\Customers\Models\CustomerCompetitionRegistration;
use App\Features\Customers\Services\MediaCodeFailures;
use App\Features\Families\Services\FamilyAccess;
use App\Features\Programmes\Services\CompetitionMediaAccessCodes;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterCustomerCompetition
{
    public function execute(User $user, string $eventUuid, string $loginCode): SchedulingEvent
    {
        return app(MediaCodeFailures::class)->attempt($user, 'login_code', $loginCode,
            ['scope' => 'competition', 'event_uuid' => $eventUuid], fn () => $this->register($user, $eventUuid, $loginCode));
    }

    private function register(User $user, string $eventUuid, string $loginCode): SchedulingEvent
    {
        abort_unless($user->canAccessCustomer(), 403);
        if (app(FamilyAccess::class)->dancers($user)->isEmpty()) {
            throw ValidationException::withMessages(['login_code' => 'Add a dancer in My Profile first.']);
        }

        return DB::transaction(function () use ($eventUuid, $loginCode, $user): SchedulingEvent {
            // Share the event lock with gallery settings so a code change cannot race verification.
            $event = SchedulingEvent::where('uuid', $eventUuid)->where('event_type', 'competition')
                ->whereNull('cancelled_at')->lockForUpdate()->first();
            if ($event?->competition_contact_id) {
                $event->setRelation('competitionContact', $event->competitionContact()->lockForUpdate()->first());
            }
            if (! $event || ! app(CompetitionMediaAccessCodes::class)->matches($event, $loginCode)) {
                throw ValidationException::withMessages(['login_code' => 'The event or login code is incorrect. Please check and try again.']);
            }
            CustomerCompetitionRegistration::updateOrCreate(
                ['user_id' => $user->id, 'scheduling_event_id' => $event->id],
                ['access_verified_at' => now()],
            );

            return $event;
        });
    }
}
