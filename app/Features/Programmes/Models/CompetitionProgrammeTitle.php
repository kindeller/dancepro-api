<?php

namespace App\Features\Programmes\Models;

use Illuminate\Database\Eloquent\Model;

class CompetitionProgrammeTitle extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['previous_titles' => 'array'];
    }
}
