<?php

namespace App\Features\Reporting\Models;

use Illuminate\Database\Eloquent\Model;

class EventRevenueSetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['days' => 'decimal:2', 'target_per_day_cents' => 'integer', 'routines' => 'integer', 'crew_wages_cents' => 'integer'];
    }
}
