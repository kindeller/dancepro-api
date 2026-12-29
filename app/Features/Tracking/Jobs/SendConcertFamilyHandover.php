<?php

namespace App\Features\Tracking\Jobs;

class SendConcertFamilyHandover extends SendConcertTrackerEmail
{
    public int $tries = 3;

    public function backoff(): array
    {
        return [60, 300];
    }
}
