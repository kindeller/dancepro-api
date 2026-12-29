<?php

namespace App\Features\Concerts\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class ConcertAccessDeadline
{
    public static function effective(?CarbonInterface $posted): ?CarbonImmutable
    {
        return $posted?->toImmutable()->timezone(config('app.timezone'))->addDays(7)->endOfDay()->startOfSecond();
    }

    public static function earliestPostedDateStillAvailable(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.timezone'))->startOfDay()->subDays(7);
    }
}
