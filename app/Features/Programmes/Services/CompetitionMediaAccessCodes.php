<?php

namespace App\Features\Programmes\Services;

use App\Features\Programmes\Models\CompetitionGallerySetting;
use App\Features\Scheduling\Models\SchedulingEvent;
use Illuminate\Support\Facades\Hash;

class CompetitionMediaAccessCodes
{
    public function matches(SchedulingEvent $event, string $code): bool
    {
        $code = strtoupper(trim($code));
        $contact = $event->competitionContact;
        if ($contact) {
            return $contact->media_access_code_hash
                ? Hash::check($code, $contact->media_access_code_hash)
                : filled($contact->code) && hash_equals(strtoupper(trim($contact->code)), $code);
        }
        $hash = $this->eventHash($event);

        return $hash && Hash::check($code, $hash);
    }

    public function fingerprint(SchedulingEvent $event): ?string
    {
        $contact = $event->competitionContact;
        $source = $contact
            ? ($contact->media_access_code_hash ?: (filled($contact->code) ? 'prefix:'.strtoupper(trim($contact->code)) : null))
            : $this->eventHash($event);

        return $source ? hash('sha256', $source) : null;
    }

    private function eventHash(SchedulingEvent $event): ?string
    {
        return CompetitionGallerySetting::where('scheduling_event_id', $event->id)->value('login_code_hash');
    }
}
