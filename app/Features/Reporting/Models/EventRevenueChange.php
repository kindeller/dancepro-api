<?php

namespace App\Features\Reporting\Models;

use Illuminate\Database\Eloquent\Model;

class EventRevenueChange extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }
}
