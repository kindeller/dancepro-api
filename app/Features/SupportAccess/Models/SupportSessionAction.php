<?php

namespace App\Features\SupportAccess\Models;

use Illuminate\Database\Eloquent\Model;

class SupportSessionAction extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resources' => 'array', 'created_at' => 'datetime'];
    }
}
