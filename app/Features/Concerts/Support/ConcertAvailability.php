<?php

namespace App\Features\Concerts\Support;

use Illuminate\Support\Carbon;

class ConcertAvailability
{
    public static function defaultExpiry(): Carbon
    {
        return now()->addYear()->endOfYear()->startOfMinute();
    }
}
